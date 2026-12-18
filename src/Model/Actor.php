<?php

declare(strict_types=1);

namespace Apify\Client\Model;

/** An Actor on the Apify platform. */
final class Actor extends ApifyResource
{
    /** The unique Actor ID. */
    public function getId(): ?string
    {
        return $this->getString('id');
    }

    /** The ID of the user who owns the Actor. */
    public function getUserId(): ?string
    {
        return $this->getString('userId');
    }

    /** The technical name of the Actor (used in API paths). */
    public function getName(): ?string
    {
        return $this->getString('name');
    }

    /** The username of the Actor's owner. */
    public function getUsername(): ?string
    {
        return $this->getString('username');
    }

    /** The human-readable title shown in the UI. */
    public function getTitle(): ?string
    {
        return $this->getString('title');
    }

    /** A description of what the Actor does. */
    public function getDescription(): ?string
    {
        return $this->getString('description');
    }

    /** Whether the Actor is publicly available in Apify Store. */
    public function isPublic(): ?bool
    {
        return $this->getBool('isPublic');
    }

    /**
     * Whether the Actor is listed in Apify Store. It is {@code null} while the listing is pending and when the response
     * does not include the field, as in the items of {@code actors()->list()}.
     */
    public function isListed(): ?bool
    {
        return $this->getBool('isListed');
    }

    /**
     * When the Actor was last listed in Apify Store (ISO-8601 string). It is {@code null} if the Actor never was listed
     * and when the response does not include the field, as in the items of {@code actors()->list()}. Delisting the
     * Actor does not clear it.
     */
    public function getListedAt(): ?string
    {
        return $this->getString('listedAt');
    }

    /**
     * When the Actor was last delisted from Apify Store (ISO-8601 string). It is {@code null} if the Actor never was
     * delisted and when the response does not include the field, as in the items of {@code actors()->list()}. Listing
     * the Actor again does not clear it.
     */
    public function getDelistedAt(): ?string
    {
        return $this->getString('delistedAt');
    }

    /** When the Actor was created (ISO-8601 string). */
    public function getCreatedAt(): ?string
    {
        return $this->getString('createdAt');
    }

    /** When the Actor was last modified (ISO-8601 string). */
    public function getModifiedAt(): ?string
    {
        return $this->getString('modifiedAt');
    }

    /** The URL for sending requests to the Server Actor, or {@code null} if it has no server interface. */
    public function getStandbyUrl(): ?string
    {
        return $this->getString('standbyUrl');
    }
}
