<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use StdOut\SimpleDataObjects\Attributes\Computed;
use StdOut\SimpleDataObjects\Attributes\Hidden;
use StdOut\SimpleDataObjects\BaseData;

final class InputOnlyParameterData extends BaseData
{
    private readonly string $slug;

    public static string $locale = 'en';

    public function __construct(
        string $title,
        public readonly int $views = 0,
        #[Hidden(except: ['admin'])]
        string $locale = 'en',
    ) {
        $this->slug = "{$locale}-".strtolower($title);
    }

    #[Computed]
    public function title(): string
    {
        return $this->slug;
    }
}
