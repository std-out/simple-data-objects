<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Casts\EncryptedCast;
use StdOut\SimpleDataObjects\Support\ClassMeta;
use StdOut\SimpleDataObjects\Support\HydratorCompiler;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\ParameterMeta;
use StdOut\SimpleDataObjects\Support\SerializerCompiler;
use StdOut\SimpleDataObjects\Tests\Fixtures\AliasedUserData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ComputedNameData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ContextHiddenData;
use StdOut\SimpleDataObjects\Tests\Fixtures\EventData;
use StdOut\SimpleDataObjects\Tests\Fixtures\HybridData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InferredEnumData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InferredEnumHolderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\InferredNestedData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NoConstructorData;
use StdOut\SimpleDataObjects\Tests\Fixtures\NonExportableData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ObjectDefaultData;
use StdOut\SimpleDataObjects\Tests\Fixtures\PaymentData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ProductData;
use StdOut\SimpleDataObjects\Tests\Fixtures\ReservedRulePrefixData;
use StdOut\SimpleDataObjects\Tests\Fixtures\SecretData;
use StdOut\SimpleDataObjects\Tests\Fixtures\Status;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;

class MetadataCacheTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir().'/sdo_test_cache_'.uniqid();
        mkdir($this->cacheDir, 0755, true);
        MetadataRegistry::flush();
    }

    protected function tearDown(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);
        MetadataRegistry::clearCache();
        MetadataRegistry::setStoragePath('');
        MetadataRegistry::flush();

        $this->removeDir($this->cacheDir);
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $name) {
            $entry = $dir.'/'.$name;
            is_dir($entry) ? $this->removeDir($entry) : unlink($entry);
        }

        rmdir($dir);
    }

    public function test_cache_file_is_created_on_first_access(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $files = glob($this->cacheDir.'/*.php');
        $this->assertNotEmpty($files);
    }

    public function test_cache_file_is_named_by_class_hash(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $files = glob($this->cacheDir.'/*.php');
        $expected = hash('sha256', UserData::class).'.meta.php';
        $this->assertSame($expected, basename($files[0]));
    }

    public function test_clear_cache_only_removes_own_meta_files(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        $foreign = $this->cacheDir.'/foreign.php';
        file_put_contents($foreign, '<?php return 1;');

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        MetadataRegistry::clearCache();

        $this->assertFileExists($foreign);
        $this->assertEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_cached_meta_produces_correct_instance(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        MetadataRegistry::flush();

        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->assertSame('Bob', $user->name);
    }

    public function test_clear_cache_removes_files(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        MetadataRegistry::clearCache();

        $files = glob($this->cacheDir.'/*.php');
        $this->assertEmpty($files);
    }

    public function test_no_cache_file_without_storage_path(): void
    {
        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $files = glob($this->cacheDir.'/*.php');
        $this->assertEmpty($files);
    }

    public function test_cached_class_meta_is_valid(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        MetadataRegistry::flush();

        $meta = MetadataRegistry::get(UserData::class);

        $this->assertNotEmpty($meta->parameters);
        $this->assertSame('name', $meta->parameters[0]->phpName);
    }

    public function test_clear_cache_is_no_op_when_storage_path_not_set(): void
    {
        MetadataRegistry::flush();
        MetadataRegistry::setStoragePath('');

        // Should not throw even when storagePath is null
        MetadataRegistry::clearCache();

        $this->assertTrue(true);
    }

    public function test_persist_creates_subdirectory_if_not_exists(): void
    {
        $subDir = $this->cacheDir.'/nested/cache';
        MetadataRegistry::setStoragePath($subDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertTrue(is_dir($subDir));
        $files = glob($subDir.'/*.php');
        $this->assertNotEmpty($files);
    }

    public function test_cache_restores_primitive_casts_via_set_state(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.99', 'available' => '1', 'meta' => '{}']);
        MetadataRegistry::flush();

        $product = ProductData::from(['sku' => 'abc', 'quantity' => '5', 'price' => '9.99', 'available' => '1', 'meta' => '{}']);

        $this->assertSame(5, $product->quantity);
        $this->assertSame('abc', $product->sku);
    }

    public function test_cache_restores_datetime_casts_via_set_state(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        EventData::from(['name' => 'Conf', 'startsAt' => '2024-06-01']);
        MetadataRegistry::flush();

        $event = EventData::from(['name' => 'Conf', 'startsAt' => '2024-06-01']);

        $this->assertSame('Conf', $event->name);
        $this->assertSame('2024-06-01', $event->startsAt->format('Y-m-d'));
    }

    public function test_cache_restores_enum_cast_via_set_state(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        PaymentData::from(['amount' => 100, 'status' => 'active']);
        MetadataRegistry::flush();

        $payment = PaymentData::from(['amount' => 100, 'status' => 'active']);

        $this->assertSame(100, $payment->amount);
    }

    public function test_encrypted_cast_is_never_persisted_to_disk(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        $cast = new EncryptedCast('TU/pBcXXXWPceeZh0Zt76EgWHOl78yIlUaMoRPQZeME=');
        $encrypted = $cast->set('secret');

        SecretData::from(['token' => $encrypted]);

        // Key material must never be written to the file cache
        $this->assertEmpty(glob($this->cacheDir.'/*.meta.php'));

        // Hydration still works via the in-memory metadata cache
        MetadataRegistry::flush();
        $secret = SecretData::from(['token' => $encrypted]);

        $this->assertSame('secret', $secret->token);
    }

    public function test_non_exportable_cast_skips_file_persistence(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        NonExportableData::from(['value' => 'test']);

        $files = glob($this->cacheDir.'/*.php');
        $this->assertEmpty($files);
    }

    public function test_non_exportable_cast_still_works_without_cache(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        $data = NonExportableData::from(['value' => 'test']);

        $this->assertSame('test', $data->value);
    }

    public function test_isexportable_returns_false_for_non_string_rule(): void
    {
        $param = new ParameterMeta(
            phpName: 'field',
            inputNames: ['field'],
            outputName: 'field',
            allowsNull: false,
            hasDefault: false,
            defaultValue: null,
            nestedDataClass: null,
            enumClass: null,
            dataCollectionClass: null,
            isHidden: false,
            ignoreIfNull: false,
            flatten: false,
            rules: [new \stdClass],
            caster: null,
        );
        $meta = new ClassMeta([$param]);

        $ref = new \ReflectionClass(MetadataRegistry::class);
        $method = $ref->getMethod('isExportable');

        $this->assertFalse($method->invoke(null, $meta));
    }

    public function test_isexportable_returns_false_for_non_string_nested_rule(): void
    {
        $param = new ParameterMeta(
            phpName: 'field',
            inputNames: ['field'],
            outputName: 'field',
            allowsNull: false,
            hasDefault: false,
            defaultValue: null,
            nestedDataClass: null,
            enumClass: null,
            dataCollectionClass: null,
            isHidden: false,
            ignoreIfNull: false,
            flatten: false,
            rules: [],
            caster: null,
            nestedRules: ['child' => [new \stdClass]],
        );
        $meta = new ClassMeta([$param]);

        $ref = new \ReflectionClass(MetadataRegistry::class);
        $method = $ref->getMethod('isExportable');

        $this->assertFalse($method->invoke(null, $meta));
    }

    public function test_inferred_dot_cascade_rules_are_persisted_to_cache(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        InferredNestedData::from(['name' => 'Ada', 'address' => ['street' => 'Ave', 'city' => 'London']]);
        MetadataRegistry::flush();

        $rules = MetadataRegistry::get(InferredNestedData::class)->validationRules;

        $this->assertSame(['required', 'string'], $rules['address.street']);
        $this->assertSame(['required', 'string'], $rules['address.city']);
        $this->assertNotEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_a_written_rule_is_never_read_as_an_inferred_enum_rule(): void
    {
        $written = 'sdo-enum:'.Status::class;

        MetadataRegistry::setStoragePath($this->cacheDir);

        foreach ([1, 2] as $_) {
            MetadataRegistry::flush();

            [, $rules] = MetadataRegistry::get(ReservedRulePrefixData::class)->validationInput([]);

            $this->assertSame('required', $rules['status'][0]);
            $this->assertInstanceOf(Enum::class, $rules['status'][1]);
            $this->assertSame($written, $rules['status'][2]);
            $this->assertSame(['sdo-enum:=x', 'string'], $rules['literal']);
            $this->assertTrue(MetadataRegistry::isPersisted(ReservedRulePrefixData::class));
        }
    }

    public function test_a_class_with_an_inferred_enum_rule_is_served_from_the_cache_file(): void
    {
        $failures = static function (): array {
            $failures = [];

            foreach ([[InferredEnumData::class, 'status'], [InferredEnumHolderData::class, 'order.status']] as [$class, $key]) {
                try {
                    $class::validate($class === InferredEnumData::class ? ['status' => 'nope'] : ['order' => ['status' => 'nope']]);
                } catch (ValidationException $e) {
                    $failures[$class] = [$e->errors()[$key], $e->validator->failed()[$key]];
                }
            }

            return $failures;
        };
        $expected = array_fill_keys(
            [InferredEnumData::class, InferredEnumHolderData::class],
            [['The selected status is invalid.'], [Enum::class => []]],
        );
        $expected[InferredEnumHolderData::class][0] = ['The selected order.status is invalid.'];

        $this->assertSame($expected, $failures());

        MetadataRegistry::setStoragePath($this->cacheDir);

        foreach ([1, 2] as $process) {
            MetadataRegistry::flush();

            $this->assertSame($expected, $failures());
        }

        foreach ([InferredEnumData::class, InferredEnumHolderData::class] as $class) {
            $this->assertTrue(MetadataRegistry::isPersisted($class));
            $this->assertArrayHasKey($class, HydratorCompiler::$hydrators);
        }

        $this->assertSame(Status::Active, InferredEnumHolderData::fromValidated(['order' => ['status' => 'active']])->order->status);
    }

    public function test_persist_silently_skips_when_file_put_contents_fails(): void
    {
        // Use a regular FILE as the storage path so mkdir and file_put_contents
        // both fail. We suppress the expected PHP warnings because we are
        // deliberately testing the failure path — not hiding a real bug.
        $fakePath = sys_get_temp_dir().'/sdo_fake_dir_'.uniqid();
        file_put_contents($fakePath, 'not-a-dir');

        MetadataRegistry::setStoragePath($fakePath);
        MetadataRegistry::flush();

        set_error_handler(static fn () => true);
        try {
            UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        } finally {
            restore_error_handler();
        }

        $this->assertTrue(true);

        unlink($fakePath);
        MetadataRegistry::setStoragePath('');
    }

    public function test_cache_file_restores_compiled_closures(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        MetadataRegistry::flush();

        $this->assertArrayNotHasKey(UserData::class, HydratorCompiler::$hydrators);

        MetadataRegistry::get(UserData::class);

        $this->assertArrayHasKey(UserData::class, HydratorCompiler::$hydrators);
        $this->assertArrayHasKey(UserData::class, SerializerCompiler::$serializers);

        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);
        $this->assertSame(['name' => 'Bob', 'email' => 'bob@example.com', 'phone' => null], $user->toArray());
    }

    public function test_cache_file_persists_and_restores_multi_alias_input_names(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        AliasedUserData::from(['uid' => 1, 'name' => 'Alice']);
        MetadataRegistry::flush();

        $this->assertArrayNotHasKey(AliasedUserData::class, HydratorCompiler::$hydrators);

        $data = AliasedUserData::from(['uid' => 2, 'name' => 'Bob']);

        $this->assertSame(2, $data->userId);
        $this->assertSame(['user_id' => 2, 'name' => 'Bob'], $data->toArray());
    }

    public function test_cache_file_persists_and_restores_computed_fields(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        ComputedNameData::from(['firstName' => 'Ada', 'lastName' => 'Lovelace']);
        MetadataRegistry::flush();

        $this->assertArrayNotHasKey(ComputedNameData::class, SerializerCompiler::$serializers);

        $data = ComputedNameData::from(['firstName' => 'Grace', 'lastName' => 'Hopper']);

        $this->assertSame('Grace Hopper', $data->toArray()['fullName']);
    }

    public function test_cache_file_restores_bound_hydrator_for_class_without_constructor(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        NoConstructorData::from(['required' => 'r', 'id' => 'first']);
        MetadataRegistry::flush();

        $this->assertArrayNotHasKey(NoConstructorData::class, HydratorCompiler::$hydrators);

        // Restoring from the file cache must bind the hydrator to the class
        // scope, since it assigns directly onto a readonly property — an
        // unbound closure restored here would fatal on the write below.
        $data = NoConstructorData::from(['required' => 'r', 'id' => 'second']);

        $this->assertSame('second', $data->id);
        $this->assertSame('r', $data->required);
    }

    public function test_legacy_cache_without_has_constructor_field_defaults_to_true(): void
    {
        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        // Simulates a .meta.php file written before hasConstructor existed —
        // the exported ClassMeta::__set_state() array simply lacks the key.
        $legacy = "<?php\n\nreturn \\StdOut\\SimpleDataObjects\\Support\\ClassMeta::__set_state(array(\n".
            "   'parameters' => array(\n  ),\n".
            "   'validationRules' => array(\n  ),\n".
            "   'pipes' => array(\n  ),\n".
            "));\n";
        file_put_contents($file, $legacy);

        MetadataRegistry::setStoragePath($this->cacheDir);
        MetadataRegistry::flush();

        $meta = MetadataRegistry::get(UserData::class);

        $this->assertTrue($meta->hasConstructor);
    }

    public function test_legacy_parameter_meta_without_via_constructor_field_defaults_to_true(): void
    {
        // Simulates a ParameterMeta::__set_state() array persisted before
        // viaConstructor existed.
        $param = ParameterMeta::__set_state([
            'phpName' => 'field',
            'inputName' => 'field',
            'allowsNull' => false,
            'hasDefault' => false,
            'defaultValue' => null,
            'nestedDataClass' => null,
            'enumClass' => null,
            'dataCollectionClass' => null,
            'isHidden' => false,
            'ignoreIfNull' => false,
            'flatten' => false,
            'rules' => [],
            'caster' => null,
        ]);

        $this->assertTrue($param->viaConstructor);
    }

    public function test_cache_file_restores_bound_hydrator_for_hybrid_class_with_readonly_extra(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        HybridData::from(['id' => '1', 'extraId' => 'first', 'extra_label' => 'L']);
        MetadataRegistry::flush();

        $this->assertArrayNotHasKey(HybridData::class, HydratorCompiler::$hydrators);

        // Restoring from the file cache must bind the hydrator to the class
        // scope, since a hybrid class's extra properties are assigned
        // directly — including the readonly one — same as the pure
        // constructor-less case.
        $data = HybridData::from(['id' => '2', 'extraId' => 'second', 'extra_label' => 'L2']);

        $this->assertSame('2', $data->id);
        $this->assertSame('second', $data->extraId);
        $this->assertSame('L2', $data->extraLabel);
    }

    public function test_to_array_uses_persisted_serializer_after_flush(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        $user = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        MetadataRegistry::flush();

        // SerializerCompiler::compile() finds the closure restored from the file
        $this->assertSame(
            ['name' => 'Alice', 'email' => 'alice@example.com', 'phone' => null],
            $user->toArray(),
        );
    }

    public function test_only_the_default_context_serializer_is_persisted(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        ContextHiddenData::from(['name' => 'Alice', 'internalNote' => 'note', 'secret' => 'x']);
        MetadataRegistry::flush();

        MetadataRegistry::get(ContextHiddenData::class);
        $this->assertArrayHasKey(ContextHiddenData::class, SerializerCompiler::$serializers);
        $this->assertArrayNotHasKey(ContextHiddenData::class, SerializerCompiler::$contextualSerializers);

        $data = ContextHiddenData::from(['name' => 'Bob', 'internalNote' => 'note', 'secret' => 'x']);
        $this->assertSame(['name' => 'Bob'], $data->toArray());
        $this->assertSame(['name' => 'Bob', 'internalNote' => 'note'], $data->toArray('admin'));

        $this->assertArrayHasKey('admin', SerializerCompiler::$contextualSerializers[ContextHiddenData::class]);
    }

    public function test_legacy_plain_meta_cache_file_still_loads(): void
    {
        $meta = MetadataRegistry::get(UserData::class);
        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        file_put_contents($file, "<?php\n\nreturn ".var_export($meta, true).";\n");

        MetadataRegistry::setStoragePath($this->cacheDir);
        MetadataRegistry::flush();

        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->assertSame('Bob', $user->name);
    }

    public function test_cache_file_from_an_older_format_is_rebuilt(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);
        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        $current = (string) file_get_contents($file);
        file_put_contents($file, preg_replace("/^    'sdo-cache-\\d+',\\n/m", '', $current, 1));
        MetadataRegistry::flush();

        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->assertSame('Bob', $user->name);
        $this->assertSame($current, file_get_contents($file));
    }

    public function test_cache_file_written_by_3_0_0_is_rebuilt(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);
        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        $current = (string) file_get_contents($file);
        $stale = preg_replace(
            "/^    'sdo-cache-\\d+',\\n    \\\$meta,\\n.*?\\n},\\n/ms",
            "    'sdo-cache-5',\n    \$meta,\n    static function (array \$d): never { throw new \\LogicException('stale hydrator'); },\n",
            $current,
            1,
        );
        $this->assertNotSame($current, $stale);
        file_put_contents($file, $stale);
        MetadataRegistry::flush();

        $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->assertSame('Bob', $user->name);
        $this->assertSame($current, file_get_contents($file));
    }

    public function test_persist_skips_when_tmp_file_cannot_be_written(): void
    {
        if (! is_dir('/proc/self')) {
            $this->markTestSkipped('Needs procfs: a directory nobody, not even root, can create files in.');
        }

        MetadataRegistry::setStoragePath('/proc/self');
        MetadataRegistry::flush();

        $user = UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertSame('Alice', $user->name);
        $this->assertFalse(MetadataRegistry::isPersisted(UserData::class));
    }

    public function test_unwritable_cache_never_breaks_never_throw_hydration(): void
    {
        if (! is_dir('/proc/self')) {
            $this->markTestSkipped('Needs procfs: a directory nobody, not even root, can create files in.');
        }

        MetadataRegistry::setStoragePath('/proc/self');
        MetadataRegistry::flush();

        set_error_handler(static function (int $level, string $message): bool {
            if ((error_reporting() & $level) === 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $level);
        });

        try {
            $result = UserData::fromResult(['name' => 'Alice', 'email' => 'alice@example.com']);
        } finally {
            restore_error_handler();
        }

        $this->assertTrue($result->ok());
    }

    public function test_persist_unlinks_tmp_when_rename_fails(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);
        MetadataRegistry::flush();

        // Pre-create the target cache file as a directory so rename fails.
        // We suppress the expected PHP warning for the same reason as above.
        $targetFile = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        mkdir($targetFile, 0755, true);

        set_error_handler(static fn () => true);
        try {
            UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);
        } finally {
            restore_error_handler();
        }

        $this->assertTrue(is_dir($targetFile));

        $tmpFiles = glob($this->cacheDir.'/*.tmp.*');
        $this->assertEmpty($tmpFiles);

        rmdir($targetFile);
    }

    public function test_encrypted_cast_refuses_serialization(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new EncryptedCast('Zwhr+hBsO4FcILE2ijKHQRWYnlFTzjcIkUHnZGuLvVE='));
    }

    public function test_encrypted_cast_redacts_debug_output(): void
    {
        ob_start();
        var_dump(new EncryptedCast('Zwhr+hBsO4FcILE2ijKHQRWYnlFTzjcIkUHnZGuLvVE='));
        $dump = (string) ob_get_clean();

        $this->assertStringContainsString('[redacted]', $dump);
        $this->assertStringNotContainsString('Zwhr+hBsO4FcILE2ijKHQRWYnlFTzjcIkUHnZGuLvVE=', $dump);
    }

    public function test_corrupt_cache_files_are_discarded_and_rebuilt(): void
    {
        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';

        foreach (["<?php\n\nreturn [", '', "<?php return 'stale';"] as $corrupt) {
            file_put_contents($file, $corrupt);
            MetadataRegistry::setStoragePath($this->cacheDir);
            MetadataRegistry::flush();

            $user = UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);

            $this->assertSame('Bob', $user->name);
            $this->assertIsArray(require $file);
        }
    }

    public function test_clear_cache_treats_glob_metacharacters_in_the_path_literally(): void
    {
        $storage = $this->cacheDir.'/env[1]';
        $sibling = $this->cacheDir.'/env1';
        mkdir($storage);
        mkdir($sibling);
        file_put_contents($sibling.'/other-app.meta.php', '<?php return 1;');
        file_put_contents($storage.'/foreign.php', '<?php return 1;');
        file_put_contents($storage.'/abc.meta.php.tmp.0123456789abcdef', 'partial');

        MetadataRegistry::setStoragePath($storage);
        UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);
        MetadataRegistry::clearCache();

        $this->assertSame(['foreign.php'], array_values(array_diff(scandir($storage), ['.', '..'])));
        $this->assertFileExists($sibling.'/other-app.meta.php');
    }

    public function test_cache_files_are_never_world_writable(): void
    {
        $previous = umask(0);

        try {
            MetadataRegistry::setStoragePath($this->cacheDir);
            UserData::from(['name' => 'Bob', 'email' => 'bob@example.com']);
        } finally {
            umask($previous);
        }

        $file = $this->cacheDir.'/'.hash('sha256', UserData::class).'.meta.php';
        clearstatcache();

        $this->assertSame(0644, fileperms($file) & 0777);
    }

    public function test_object_defaults_without_set_state_are_not_persisted(): void
    {
        MetadataRegistry::setStoragePath($this->cacheDir);

        foreach ([1, 2] as $request) {
            MetadataRegistry::flush();

            $data = ObjectDefaultData::from(['name' => "request {$request}"]);

            $this->assertTrue($data->settings->enabled);
        }

        $this->assertFalse(MetadataRegistry::isPersisted(ObjectDefaultData::class));
    }
}
