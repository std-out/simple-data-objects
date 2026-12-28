<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests;

use PHPUnit\Framework\TestCase;
use StdOut\SimpleDataObjects\Support\MetadataRegistry;
use StdOut\SimpleDataObjects\Support\TypeScriptGenerator;
use StdOut\SimpleDataObjects\Tests\Fixtures\InputOnlyParameterData;

class InputOnlyParameterTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::flush();
    }

    public function test_a_parameter_without_a_property_is_read_but_never_written(): void
    {
        $data = InputOnlyParameterData::from(['title' => 'Hello', 'views' => 3, 'locale' => 'uk']);

        $this->assertSame(['views' => 3, 'title' => 'uk-hello'], $data->toArray());
        $this->assertSame(['views' => 3, 'title' => 'uk-hello'], $data->toArray('admin'));
        $this->assertSame('{"views":3,"title":"uk-hello"}', $data->toJson());
        $this->assertSame(['views', 'title'], array_keys(InputOnlyParameterData::jsonSchema()['properties']));
        $this->assertSame("export interface InputOnlyParameterData {\n  views: number;\n  title: unknown;\n}\n\n", TypeScriptGenerator::generate([InputOnlyParameterData::class]));
    }

    public function test_comparison_reads_only_what_the_object_holds(): void
    {
        $data = new InputOnlyParameterData('Hello');

        $this->assertTrue($data->equals(new InputOnlyParameterData('HELLO')));
        $this->assertFalse($data->equals(new InputOnlyParameterData('Bye')));
        $this->assertSame(['title' => ['en-hello', 'en-bye']], $data->diff(new InputOnlyParameterData('Bye')));
    }

    public function test_with_copies_when_every_input_only_parameter_is_passed(): void
    {
        $data = new InputOnlyParameterData('Hello', 1);

        $this->assertSame(['views' => 2, 'title' => 'de-bye'], $data->with(title: 'Bye', views: 2, locale: 'de')->toArray());
        $this->assertSame(['views' => 1, 'title' => 'de-bye'], $data->with(title: 'Bye', locale: 'de')->toArray());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot copy '.InputOnlyParameterData::class.': no property holds the value of "locale" — pass it to with().');

        $data->with(title: 'Bye');
    }
}
