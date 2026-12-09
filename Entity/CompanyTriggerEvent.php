<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

class CompanyTriggerEvent
{
    public const TABLE_NAME = 'company_point_trigger_events';

    private ?int $id = null;

    private ?string $name = null;

    private ?string $description = null;

    private ?string $type = null;

    private int $order = 0;

    /**
     * @var array<mixed>
     */
    private array $properties = [];

    private ?CompanyTrigger $trigger = null;

    /**
     * @var array<string, array{0: mixed, 1: mixed}>
     */
    private array $changes = [];

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->setCustomRepositoryClass(CompanyTriggerEventRepository::class)
            ->addIndex(['type'], 'trigger_type_search');

        $builder->addIdColumns();

        $builder->createField('type', 'string')
            ->length(50)
            ->build();

        $builder->createField('order', 'integer')
            ->columnName('action_order')
            ->build();

        $builder->addField('properties', 'array');

        $builder->createManyToOne('trigger', CompanyTrigger::class)
            ->inversedBy('events')
            ->addJoinColumn('trigger_id', 'id', false, false, 'CASCADE')
            ->build();
    }

    private function isChanged(string $prop, mixed $val): void
    {
        if ($this->$prop != $val) {
            $this->changes[$prop] = [$this->$prop, $val];
        }
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    /**
     * @return array{id: ?int, name: ?string, description: ?string, type: ?string, order: int, properties: array<mixed>}
     */
    public function convertToArray(): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'type'        => $this->type,
            'order'       => $this->order,
            'properties'  => $this->properties,
        ];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->isChanged('name', $name);
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->isChanged('description', $description);
        $this->description = $description;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->isChanged('type', $type);
        $this->type = $type;

        return $this;
    }

    public function getOrder(): int
    {
        return $this->order;
    }

    public function setOrder(int $order): self
    {
        $this->isChanged('order', $order);
        $this->order = $order;

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function getProperties(): array
    {
        return $this->properties;
    }

    /**
     * @param array<mixed> $properties
     */
    public function setProperties(array $properties): self
    {
        $this->isChanged('properties', $properties);
        $this->properties = $properties;

        return $this;
    }

    public function getTrigger(): ?CompanyTrigger
    {
        return $this->trigger;
    }

    public function setTrigger(CompanyTrigger $trigger): self
    {
        $this->trigger = $trigger;

        return $this;
    }
}
