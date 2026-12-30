<?php

declare(strict_types=1);

namespace BehatOrmContext\Tests\Fixtures;

enum Role: string
{
    case Admin = 'admin';
    case User = 'user';
}
