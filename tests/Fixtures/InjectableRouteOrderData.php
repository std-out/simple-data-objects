<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use Illuminate\Http\Request;

final class InjectableRouteOrderData extends InjectableOrderData
{
    public static function fromRequest(Request $request): static
    {
        return self::fromValidated(['id' => 'from-route'] + $request->all());
    }
}
