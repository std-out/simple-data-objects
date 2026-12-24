<?php

declare(strict_types=1);

namespace StdOut\SimpleDataObjects\Tests\Fixtures;

use DateTimeImmutable;
use StdOut\SimpleDataObjects\Attributes\Cast;
use StdOut\SimpleDataObjects\Attributes\Flatten;
use StdOut\SimpleDataObjects\Attributes\Hidden;
use StdOut\SimpleDataObjects\Attributes\IgnoreIfNull;
use StdOut\SimpleDataObjects\Attributes\MapPropertyName;
use StdOut\SimpleDataObjects\Attributes\Sensitive;
use StdOut\SimpleDataObjects\BaseData;
use StdOut\SimpleDataObjects\Casts\DateTimeImmutableCast;
use StdOut\SimpleDataObjects\Concerns\HasSensitiveFields;
use StdOut\SimpleDataObjects\Concerns\WireableData;
use StdOut\SimpleDataObjects\Optional;

class ParentPrivateData extends BaseData
{
    use HasSensitiveFields;
    use WireableData;

    public function __construct(
        #[MapPropertyName('api_token')]
        private readonly string $token,
        #[Cast(new DateTimeImmutableCast('Y-m-d'))]
        private readonly DateTimeImmutable $day,
        private readonly UserData $owner,
        #[Flatten]
        private readonly ContextHiddenData $detail,
        #[Hidden(except: ['admin'])]
        private readonly string $audit,
        public readonly string $label,
        private readonly string|Optional $nick,
        #[IgnoreIfNull]
        private readonly string|Optional|null $bio,
        #[IgnoreIfNull]
        private readonly ?string $note = null,
        #[Hidden, Sensitive]
        private readonly ?string $pin = null,
    ) {}

    /** @return list<mixed> */
    public function values(): array
    {
        return [$this->token, $this->day, $this->owner, $this->detail, $this->audit, $this->note, $this->nick, $this->bio, $this->pin];
    }
}
