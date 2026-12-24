<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use StdOut\SimpleDataObjects\Laravel\SimpleDataObjectsServiceProvider;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Tests\Fixtures\StrictOrderData;
use StdOut\SimpleDataObjects\Tests\Fixtures\UserData;
use StdOut\SimpleDataObjects\Tests\Laravel\TestCase;

class ServiceProviderTest extends TestCase
{
    private const string FRAMEWORK_TASKS = 'config,cache,compiled,events,routes,views';

    private string $cacheDir;

    /** @var array{0: array<string, string>, 1: array<string, string>} */
    private array $optimizeTasks;

    protected function setUp(): void
    {
        $this->optimizeTasks = [ServiceProvider::$optimizeCommands, ServiceProvider::$optimizeClearCommands];
        ServiceProvider::$optimizeCommands = [];
        ServiceProvider::$optimizeClearCommands = [];

        parent::setUp();

        $this->cacheDir = sys_get_temp_dir().'/sdo_provider_test_'.uniqid();
        MetadataRegistry::flush();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->cacheDir)) {
            foreach (glob($this->cacheDir.'/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->cacheDir);
        }

        parent::tearDown();

        [ServiceProvider::$optimizeCommands, ServiceProvider::$optimizeClearCommands] = $this->optimizeTasks;
    }

    public function test_config_is_merged_with_defaults(): void
    {
        $this->assertTrue(config('simple-data-objects.inject_from_request'));
        $this->assertSame([app_path('Data')], config('simple-data-objects.paths'));
        $this->assertNull(config('simple-data-objects.cache_path'));
        $this->assertSame('throw', config('simple-data-objects.unknown_enum'));
        $this->assertFalse(MetadataRegistry::unknownEnumAsNull());
    }

    public function test_boot_applies_configured_unknown_enum_mode(): void
    {
        config(['simple-data-objects.unknown_enum' => 'null']);

        (new SimpleDataObjectsServiceProvider($this->app))->boot();

        $this->assertTrue(MetadataRegistry::unknownEnumAsNull());
        $this->assertNull(StrictOrderData::from(['status' => 'refunded'])->status);
    }

    public function test_sdo_warm_fails_without_a_cache_path(): void
    {
        $exit = Artisan::call('sdo:warm', [
            'paths' => [__DIR__.'/Fixtures'],
        ]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('No cache path configured', Artisan::output());
    }

    public function test_sdo_warm_fails_without_any_paths(): void
    {
        config(['simple-data-objects.paths' => []]);

        $exit = Artisan::call('sdo:warm', [
            '--cache' => $this->cacheDir,
        ]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('No source paths given', Artisan::output());
    }

    public function test_sdo_warm_warms_discovered_data_classes(): void
    {
        $exit = Artisan::call('sdo:warm', [
            'paths' => [__DIR__.'/Fixtures/UserData.php'],
            '--cache' => $this->cacheDir,
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('warmed', Artisan::output());
        $this->assertNotEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_sdo_warm_warns_when_no_data_classes_are_found(): void
    {
        $exit = Artisan::call('sdo:warm', [
            // The abstract Testbench TestCase itself — not a BaseData subclass at all.
            'paths' => [__DIR__.'/Laravel/TestCase.php'],
            '--cache' => $this->cacheDir,
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('No concrete BaseData subclasses found', Artisan::output());
    }

    public function test_sdo_warm_reports_skipped_for_non_exportable_metadata(): void
    {
        $exit = Artisan::call('sdo:warm', [
            'paths' => [__DIR__.'/Fixtures/NonExportableData.php'],
            '--cache' => $this->cacheDir,
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('skipped', Artisan::output());
        $this->assertEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_sdo_warm_uses_configured_paths_and_cache_when_no_options_given(): void
    {
        config([
            'simple-data-objects.paths' => [__DIR__.'/Fixtures/UserData.php'],
            'simple-data-objects.cache_path' => $this->cacheDir,
        ]);

        $exit = Artisan::call('sdo:warm');

        $this->assertSame(0, $exit);
        $this->assertNotEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_boot_applies_configured_cache_path_to_metadata_registry(): void
    {
        config(['simple-data-objects.cache_path' => $this->cacheDir]);

        // The app is already booted (config was set after boot() ran in
        // setUp) — re-run boot() on a fresh provider instance to prove the
        // wiring itself works, without relying on sdo:warm (which sets its
        // own storage path directly via CacheWarmer::warm()).
        (new SimpleDataObjectsServiceProvider($this->app))->boot();

        UserData::from(['name' => 'Alice', 'email' => 'alice@example.com']);

        $this->assertNotEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_optimize_skips_warming_without_a_cache_path(): void
    {
        $this->assertNotContains('sdo:warm', ServiceProvider::$optimizeCommands);
        $this->assertContains('sdo:clear', ServiceProvider::$optimizeClearCommands);

        Artisan::call('optimize', ['--except' => self::FRAMEWORK_TASKS]);

        $this->assertStringNotContainsString('simple-data-objects', Artisan::output());

        Artisan::call('optimize:clear', ['--except' => self::FRAMEWORK_TASKS]);

        $this->assertMatchesRegularExpression('/simple-data-objects.*DONE/', Artisan::output());
    }

    public function test_optimize_warms_the_configured_cache_and_optimize_clear_empties_it(): void
    {
        config([
            'simple-data-objects.paths' => [__DIR__.'/Fixtures/UserData.php'],
            'simple-data-objects.cache_path' => $this->cacheDir,
        ]);

        (new SimpleDataObjectsServiceProvider($this->app))->boot();

        Artisan::call('optimize', ['--except' => self::FRAMEWORK_TASKS]);

        $this->assertMatchesRegularExpression('/simple-data-objects.*DONE/', Artisan::output());
        $this->assertNotEmpty(glob($this->cacheDir.'/*.meta.php'));

        Artisan::call('optimize:clear', ['--except' => self::FRAMEWORK_TASKS]);

        $this->assertMatchesRegularExpression('/simple-data-objects.*DONE/', Artisan::output());
        $this->assertEmpty(glob($this->cacheDir.'/*.meta.php'));
    }

    public function test_sdo_clear_succeeds(): void
    {
        $exit = Artisan::call('sdo:clear');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('cleared', Artisan::output());
    }

    public function test_sdo_typescript_fails_without_an_output_path(): void
    {
        $exit = Artisan::call('sdo:typescript', [
            'paths' => [__DIR__.'/Fixtures'],
        ]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('No output path configured', Artisan::output());
    }

    public function test_sdo_typescript_fails_without_any_paths(): void
    {
        config(['simple-data-objects.paths' => []]);

        $exit = Artisan::call('sdo:typescript', [
            '--output' => $this->cacheDir.'/types.d.ts',
        ]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('No source paths given', Artisan::output());
    }

    public function test_sdo_typescript_generates_discovered_data_classes(): void
    {
        $exit = Artisan::call('sdo:typescript', [
            'paths' => [__DIR__.'/Fixtures/UserData.php'],
            '--output' => $this->cacheDir.'/types.d.ts',
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('generated', Artisan::output());
        $this->assertStringContainsString('export interface UserData', file_get_contents($this->cacheDir.'/types.d.ts'));
    }

    public function test_sdo_typescript_warns_when_no_data_classes_are_found(): void
    {
        $exit = Artisan::call('sdo:typescript', [
            'paths' => [__DIR__.'/Laravel/TestCase.php'],
            '--output' => $this->cacheDir.'/types.d.ts',
        ]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('No concrete BaseData subclasses found', Artisan::output());
    }

    public function test_sdo_typescript_fails_when_output_directory_cannot_be_created(): void
    {
        // A regular FILE where the output directory should be — mkdir() fails
        // even for root, unlike a permissions-based block.
        $blocked = $this->cacheDir.'_blocked';
        file_put_contents($blocked, 'not-a-dir');

        set_error_handler(static fn () => true);
        try {
            $exit = Artisan::call('sdo:typescript', [
                'paths' => [__DIR__.'/Fixtures/UserData.php'],
                '--output' => $blocked.'/types.d.ts',
            ]);
        } finally {
            restore_error_handler();
            unlink($blocked);
        }

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Could not create directory', Artisan::output());
    }

    public function test_sdo_typescript_fails_when_output_file_cannot_be_written(): void
    {
        // A directory at the exact output path — file_put_contents() fails
        // even for root, since a directory can't be opened as a file stream.
        mkdir($this->cacheDir, 0755, true);
        $blocked = $this->cacheDir.'/types.d.ts';
        mkdir($blocked);

        set_error_handler(static fn () => true);
        try {
            $exit = Artisan::call('sdo:typescript', [
                'paths' => [__DIR__.'/Fixtures/UserData.php'],
                '--output' => $blocked,
            ]);
        } finally {
            restore_error_handler();
            rmdir($blocked);
        }

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Could not write to', Artisan::output());
    }

    public function test_sdo_typescript_uses_configured_paths_and_output_when_no_options_given(): void
    {
        config([
            'simple-data-objects.paths' => [__DIR__.'/Fixtures/UserData.php'],
            'simple-data-objects.typescript_output' => $this->cacheDir.'/types.d.ts',
        ]);

        $exit = Artisan::call('sdo:typescript');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('export interface UserData', file_get_contents($this->cacheDir.'/types.d.ts'));
    }
}
