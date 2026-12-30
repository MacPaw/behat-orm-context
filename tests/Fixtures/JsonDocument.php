<?php

declare(strict_types=1);

namespace BehatOrmContext\Tests\Fixtures;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class JsonDocument
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    public int $id;

    #[ORM\Column(type: 'json', nullable: true)]
    public mixed $meta;

    /** @var list<Role>|null */
    #[ORM\Column(type: 'json', nullable: true, enumType: Role::class)]
    public ?array $roles;

    /**
     * @param list<Role>|null $roles
     */
    public function __construct(int $id, mixed $meta, ?array $roles = null)
    {
        $this->id = $id;
        $this->meta = $meta;
        $this->roles = $roles;
    }
}
