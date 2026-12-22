<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Mautic\CategoryBundle\Entity\Category;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\CoreBundle\Entity\FormEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;

class CompanyTrigger extends FormEntity
{
    public const TABLE_NAME = 'company_point_triggers';

    public const TYPE_POINTS          = 'points';
    public const TYPE_MEMBER_ACTIVITY = 'member_activity';

    public const ACTIVITY_FIRST_EVER             = 'first_contact_activity_ever';
    public const ACTIVITY_FIRST_WITHIN_30_DAYS   = 'first_contact_activity_within_30_days';
    public const ACTIVITY_FIRST_OF_NEW_CONTACT   = 'first_activity_of_new_contact';
    public const ACTIVITY_EVERY_OF_A_CONTACT     = 'every_activity_of_a_contact';
    public const ACTIVITY_EVERY_OF_KNOWN_CONTACT = 'every_activity_of_a_known_contact';

    private ?int $id = null;

    private ?string $name = null;

    private ?string $description = null;

    private ?\DateTimeInterface $publishUp = null;

    private ?\DateTimeInterface $publishDown = null;

    private string $type = '';

    private int $points = 0;

    private string $color = 'a0acb8';

    private ?string $memberActivity = null;

    /**
     * @var array{operator?: string, segments?: array<int|string>}|null
     */
    private ?array $companySegmentMembershipFilter = null;

    private ?Category $category = null;

    /**
     * @var Collection<int|string, CompanyTriggerEvent>
     */
    protected Collection $events;

    public function __construct()
    {
        $this->events = new ArrayCollection();
    }

    public function __clone()
    {
        $this->id     = null;
        $this->events = new ArrayCollection();

        parent::__clone();
    }

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->setCustomRepositoryClass(CompanyTriggerRepository::class);

        $builder->addIdColumns();
        $builder->addPublishDates();

        $builder->createField('type', 'string')
            ->build();

        $builder->addField('points', 'integer');

        $builder->createField('color', 'string')
            ->length(7)
            ->build();

        $builder->createField('memberActivity', 'string')
            ->columnName('member_activity')
            ->nullable()
            ->build();

        $builder->createField('companySegmentMembershipFilter', 'json')
            ->columnName('company_segment_membership_filter')
            ->nullable()
            ->build();

        $builder->addCategory();

        $builder->createOneToMany('events', CompanyTriggerEvent::class)
            ->setIndexBy('id')
            ->setOrderBy(['order' => 'ASC'])
            ->mappedBy('trigger')
            ->cascadeAll()
            ->fetchExtraLazy()
            ->build();
    }

    public static function loadValidatorMetadata(ClassMetadata $metadata): void
    {
        $metadata->addPropertyConstraint('name', new Assert\NotBlank(message: 'mautic.core.name.required'));
    }

    /**
     * @param string $prop
     * @param mixed  $val
     */
    protected function isChanged($prop, $val): void
    {
        if ('events' === $prop) {
            // The event changes are already computed, so they are only added.
            $this->changes[$prop][$val[0]] = $val[1];
        } else {
            parent::isChanged($prop, $val);
        }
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

    public function addTriggerEvent(int|string $key, CompanyTriggerEvent $event): self
    {
        if ($changes = $event->getChanges()) {
            $this->isChanged('events', [$key, $changes]);
        }
        $this->events[$key] = $event;

        return $this;
    }

    /**
     * @return Collection<int|string, CompanyTriggerEvent>
     */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    public function getPublishUp(): ?\DateTimeInterface
    {
        return $this->publishUp;
    }

    public function setPublishUp(?\DateTimeInterface $publishUp): self
    {
        $this->isChanged('publishUp', $publishUp);
        $this->publishUp = $publishUp;

        return $this;
    }

    public function getPublishDown(): ?\DateTimeInterface
    {
        return $this->publishDown;
    }

    public function setPublishDown(?\DateTimeInterface $publishDown): self
    {
        $this->isChanged('publishDown', $publishDown);
        $this->publishDown = $publishDown;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->isChanged('type', $type);
        $this->type = $type;
    }

    public function getPoints(): int
    {
        return $this->points;
    }

    public function setPoints(?int $points): void
    {
        $this->isChanged('points', (int) $points);
        $this->points = (int) $points;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(?string $color): void
    {
        $this->isChanged('color', $color);
        $this->color = (string) $color;
    }

    public function getMemberActivity(): ?string
    {
        return $this->memberActivity;
    }

    public function setMemberActivity(?string $memberActivity): void
    {
        $this->isChanged('memberActivity', $memberActivity);
        $this->memberActivity = $memberActivity;
    }

    /**
     * @return array{operator?: string, segments?: array<int|string>}|null
     */
    public function getCompanySegmentMembershipFilter(): ?array
    {
        return $this->companySegmentMembershipFilter;
    }

    /**
     * @param array{operator?: string, segments?: array<int|string>|null} $filter
     */
    public function setCompanySegmentMembershipFilter(array $filter): void
    {
        if (!in_array($filter['operator'] ?? null, ['in', 'notIn'], true) || !is_array($filter['segments'] ?? null)) {
            return;
        }

        $this->isChanged('companySegmentMembershipFilter', $filter);
        $this->companySegmentMembershipFilter = $filter;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): void
    {
        $this->isChanged('category', $category);
        $this->category = $category;
    }
}
