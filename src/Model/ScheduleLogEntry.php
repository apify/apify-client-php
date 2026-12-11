<?php

declare(strict_types=1);

namespace Apify\Client\Model;

/** One entry of the invocation log of a schedule, written each time the schedule fires. */
final class ScheduleLogEntry extends ApifyResource
{
    /** The message of the entry, such as {@code "Schedule invoked"} or the reason an invocation failed. */
    public function getMessage(): ?string
    {
        return $this->getString('message');
    }

    /** The level of the entry, such as {@code INFO} or {@code ERROR}. */
    public function getLevel(): ?string
    {
        return $this->getString('level');
    }

    /** When the entry was created, as an ISO 8601 date-time string. */
    public function getCreatedAt(): ?string
    {
        return $this->getString('createdAt');
    }
}
