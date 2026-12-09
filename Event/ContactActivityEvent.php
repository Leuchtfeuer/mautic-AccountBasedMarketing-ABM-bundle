<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched before LeadRepository::updateLastActive() writes the new value.
 */
final class ContactActivityEvent extends Event
{
    public function __construct(
        private readonly int $contactId,
    ) {
    }

    public function getContactId(): int
    {
        return $this->contactId;
    }
}
