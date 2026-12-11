<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Integration;

use Apify\Client\Options\ListOptions;

final class ScheduleIntegrationTest extends IntegrationTestCase
{
    /**
     * @return array<string,mixed>
     */
    private static function scheduleDef(string $name): array
    {
        return [
            'name' => $name,
            'cronExpression' => '0 0 * * *',
            'isEnabled' => false,
            'isExclusive' => true,
            'actions' => [],
        ];
    }

    public function testListSchedules(): void
    {
        $client = $this->requireClient();
        $page = $client->schedules()->list(new ListOptions(limit: 5));
        self::assertLessThanOrEqual(5, count($page->getItems()));
        self::assertSame(count($page->getItems()), $page->getCount());
        self::assertGreaterThanOrEqual(count($page->getItems()), $page->getTotal());
    }

    public function testGetSchedule(): void
    {
        $client = $this->requireClient();
        $sch = $client->schedules()->create(self::scheduleDef(self::uniqueName('sch-get')));
        try {
            $got = $client->schedule((string) $sch->getId())->get();
            self::assertNotNull($got);
            self::assertSame($sch->getId(), $got->getId());
        } finally {
            $client->schedule((string) $sch->getId())->delete();
        }
    }

    public function testIterateSchedules(): void
    {
        $client = $this->requireClient();
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $ids[] = (string) $client->schedules()->create(self::scheduleDef(self::uniqueName('iter-sch')))->getId();
        }
        try {
            // Retried with backoff: schedule listing is eventually consistent under concurrent load.
            self::assertEventuallyIterated($ids, static function () use ($client): array {
                $seen = [];
                foreach ($client->schedules()->iterate(new ListOptions(desc: true), 2) as $schedule) {
                    $seen[(string) $schedule->getId()] = true;
                }
                return $seen;
            }, 'schedule');
        } finally {
            foreach ($ids as $id) {
                $client->schedule($id)->delete();
            }
        }
    }

    public function testScheduleCrudFlow(): void
    {
        $client = $this->requireClient();
        $sch = $client->schedules()->create(self::scheduleDef(self::uniqueName('sch-crud')));
        try {
            $schedule = $client->schedule((string) $sch->getId());
            self::assertNotNull($schedule->get());
            $updated = $schedule->update(['cronExpression' => '0 12 * * *']);
            self::assertSame('0 12 * * *', $updated->getCronExpression());
            // A fresh schedule may have no invocations yet (an empty list), which is a valid result;
            // any entry it does have carries the documented fields.
            foreach ($schedule->getLog() as $entry) {
                self::assertNotNull($entry->getMessage());
                self::assertNotNull($entry->getLevel());
                self::assertNotNull($entry->getCreatedAt());
            }
        } finally {
            $client->schedule((string) $sch->getId())->delete();
        }
    }

    public function testScheduleNotificationsRoundTrip(): void
    {
        // `notifications` (apify-docs #3087: ScheduleNotifications) is not exposed via a typed
        // Schedule getter, only the generic ApifyResource::get() fallback, since this client passes
        // create/update bodies through untyped (see client requirements) — this proves the field
        // actually round-trips through the real API rather than only through this client's own types.
        $client = $this->requireClient();
        $def = self::scheduleDef(self::uniqueName('sch-notif'));
        $def['notifications'] = ['email' => true];
        $sch = $client->schedules()->create($def);
        try {
            self::assertSame(['email' => true], $sch->get('notifications'));

            $updated = $client->schedule((string) $sch->getId())->update(['notifications' => ['email' => false]]);
            self::assertSame(['email' => false], $updated->get('notifications'));
        } finally {
            $client->schedule((string) $sch->getId())->delete();
        }
    }
}
