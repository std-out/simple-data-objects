<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\BaseData;

final class MisconfiguredHookData extends BaseData
{
    public string $tag {
        set(#[\SensitiveParameter] string $value) {
            $this->tag = VariadicConstructorData::from(['tags' => $value])->toJson();
        }
    }

    public function __construct(public readonly string $name) {}
}
