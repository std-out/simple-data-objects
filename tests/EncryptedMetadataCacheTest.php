<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\ConfigurableKeyring;
use StdOut\SimpleDataObjects\Tests\Fixtures\KeyReferencesData;
use StdOut\SimpleDataObjects\Tests\Fixtures\LiteralLegacyKeyData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SecretData;
use StdOut\SimpleDataObjects\Tests\Fixtures\StaticKeyProvider;

class EncryptedMetadataCacheTest extends TestCase
{
    private const string ENV = 'SDO_TEST_ENCRYPTION_KEY';

    private const string ENV_KEY = 'TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME=';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/sdo_encrypted_'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        putenv(self::ENV.'='.self::ENV_KEY);
        ConfigurableKeyring::$keys = ['k1' => str_repeat("\x01", 32), 'k2' => base64_encode(str_repeat("\x02", 32))];
        ConfigurableKeyring::$current = 'k1';
        MetadataRegistry::setStoragePath($this->dir);
        MetadataRegistry::flush();
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setStoragePath($this->dir);
        MetadataRegistry::clearCache();
        MetadataRegistry::setStoragePath('');
        MetadataRegistry::flush();
        putenv(self::ENV);
        rmdir($this->dir);
    }

    private function cacheFile(string $class): string
    {
        return $this->dir.'/'.hash('sha256', $class).'.meta.php';
    }

    private static function data(): KeyReferencesData
    {
        return new KeyReferencesData('Alice', 'env secret', 'provider secret', 'keyring secret', 'note secret');
    }

    private function reload(): void
    {
        MetadataRegistry::flush();
        MetadataRegistry::get(KeyReferencesData::class);

        $this->assertArrayHasKey(KeyReferencesData::class, HydratorCompiler::$hydrators);
    }

    public function test_a_class_with_referenced_keys_is_persisted_and_works_from_the_cache_file(): void
    {
        $sealed = self::data()->toArray();

        $this->assertTrue(MetadataRegistry::isPersisted(KeyReferencesData::class));

        $this->reload();
        $loaded = KeyReferencesData::from($sealed);

        $this->assertEquals(self::data(), $loaded);
        $this->assertTrue($loaded->equals(self::data()));

        $resealed = $loaded->toArray();

        $this->assertNotSame($sealed['env'], $resealed['env']);
        $this->assertStringNotContainsString('secret', (string) json_encode($resealed));

        MetadataRegistry::setStoragePath('');
        MetadataRegistry::flush();

        $this->assertEquals(self::data(), KeyReferencesData::from($resealed));
    }

    public function test_the_cache_file_holds_no_key_material(): void
    {
        MetadataRegistry::get(KeyReferencesData::class);
        $code = (string) file_get_contents($this->cacheFile(KeyReferencesData::class));

        $this->assertStringContainsString("env: '".self::ENV."'", $code);

        $legacy = array_map(static fn (string $key): string => (string) base64_decode($key, true), [self::ENV_KEY, new StaticKeyProvider()->key()]);
        $ring = [str_repeat("\x01", 32), str_repeat("\x02", 32)];
        $secrets = [
            ...$legacy,
            ...$ring,
            ...array_map(static fn (string $key): string => sodium_crypto_generichash($key, '', 32), [...$legacy, self::ENV_KEY, new StaticKeyProvider()->key()]),
            ...array_map(static fn (string $key): string => sodium_crypto_kdf_derive_from_key(32, 1, 'SDOcrypt', $key), $ring),
        ];

        foreach ($secrets as $secret) {
            foreach ([$secret, base64_encode($secret), rtrim(base64_encode($secret), '='), bin2hex($secret), trim(var_export($secret, true), "'")] as $form) {
                $this->assertStringNotContainsString($form, $code);
            }
        }
    }

    public function test_a_class_with_a_literal_key_is_not_persisted_and_its_stale_file_is_removed(): void
    {
        foreach ([SecretData::class, LiteralLegacyKeyData::class] as $class) {
            file_put_contents($this->cacheFile($class), "<?php return 'stale';");

            MetadataRegistry::get($class);

            $this->assertFalse(MetadataRegistry::isPersisted($class));
        }

        $this->assertNull(new EncryptedCast(self::ENV_KEY)->referenceSource());
        $this->assertFalse(method_exists(EncryptedCast::class, '__set_state'));
    }

    public function test_the_keyring_can_be_rotated_without_rebuilding_the_cache_file(): void
    {
        $old = self::data()->toArray();
        $code = file_get_contents($this->cacheFile(KeyReferencesData::class));

        ConfigurableKeyring::$current = 'k2';
        $this->reload();
        $new = KeyReferencesData::from($old)->toArray();

        $this->assertStringStartsWith('v2:k1:', $old['keyring']);
        $this->assertStringStartsWith('v2:k2:', $new['keyring']);
        $this->assertSame('keyring secret', KeyReferencesData::from($new)->keyring);
        $this->assertSame($code, file_get_contents($this->cacheFile(KeyReferencesData::class)));
    }

    public function test_a_missing_key_is_reported_and_leaves_the_cache_file_in_place(): void
    {
        $sealed = self::data()->toArray();
        MetadataRegistry::flush();
        putenv(self::ENV);

        try {
            KeyReferencesData::from($sealed);
            $this->fail('Expected a RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertSame("Environment variable '".self::ENV."' is not set or empty.", $e->getMessage());
        }

        $this->assertTrue(MetadataRegistry::isPersisted(KeyReferencesData::class));

        putenv(self::ENV.'='.self::ENV_KEY);

        $this->assertSame('env secret', KeyReferencesData::from($sealed)->env);
    }
}
