<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------
    | Metadata cache path
    |--------------------------------------------------------------------
    |
    | When set, StdOut\SimpleDataObjects\Support\MetadataRegistry persists
    | compiled hydrator/serializer closures to this directory, and `sdo:warm`
    | writes here by default. Leave null to keep the in-memory-only cache
    | (fine for most apps; see docs/laravel/service-provider.md).
    |
    */
    'cache_path' => null,

    /*
    |--------------------------------------------------------------------
    | Data object source paths
    |--------------------------------------------------------------------
    |
    | Scanned by `sdo:warm`/`sdo:typescript` when no paths are given on the
    | command line, and used as the default output directory for `make:data`.
    |
    */
    'paths' => [
        app_path('Data'),
    ],

    /*
    |--------------------------------------------------------------------
    | TypeScript output file
    |--------------------------------------------------------------------
    |
    | Where `sdo:typescript` writes the generated .d.ts file when --output
    | isn't given. Must be set to use the command without --output.
    |
    */
    'typescript_output' => null,

    /*
    |--------------------------------------------------------------------
    | Controller injection
    |--------------------------------------------------------------------
    |
    | When true, type-hinting a BaseData subclass that uses
    | HasLaravelIntegration as a controller method parameter auto-hydrates
    | it from the current request via fromRequest() — no FormRequest
    | needed. Set to false to disable this container-level binding.
    |
    */
    'inject_from_request' => true,

    'hydration_errors_as_422' => false,

    /*
    |--------------------------------------------------------------------
    | Unknown enum values
    |--------------------------------------------------------------------
    |
    | What hydration does with a non-null value that matches no case of a
    | nullable enum property: 'throw' raises DataHydrationException, 'null'
    | hydrates null. Non-nullable enum properties always throw, and an
    | explicit #[Cast] on the property takes precedence. Put
    | #[UnknownEnumAsNull] on a data class to opt in for that class only.
    |
    */
    'unknown_enum' => 'throw',

];
