<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;

/**
 * Which discussions each reader was shown in the 推荐 list, and when (x-algorithm's
 * "previously served" side effect): the next refresh puts others first.
 * A reader is a member ("u:12") or a guest's browser session ("s:<hash>").
 * Rows older than a week are of no use and are cleared now and then.
 */
class Impressions
{
    public const TABLE = 'for_you_impressions';
    private const KEEP_DAYS = 7;

    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /** @return array<int, Carbon> discussion id => when it was last shown */
    public function lastServed(string $viewer, array $ids): array
    {
        $served = [];
        $rows = $this->db->table(self::TABLE)
            ->where('viewer', $viewer)
            ->whereIn('discussion_id', $ids)
            ->where('served_at', '>=', Carbon::now()->subDays(self::KEEP_DAYS))
            ->groupBy('discussion_id')
            ->selectRaw('discussion_id, max(served_at) as at')
            ->get();

        foreach ($rows as $row) {
            $served[(int) $row->discussion_id] = Carbon::parse($row->at, 'UTC');
        }

        return $served;
    }

    /** @param int[] $ids */
    public function record(string $viewer, array $ids): void
    {
        if (! $ids) return;

        $now = Carbon::now();
        $this->db->table(self::TABLE)->insert(array_map(fn ($id) => [
            'viewer' => $viewer,
            'discussion_id' => $id,
            'served_at' => $now,
        ], array_values($ids)));

        if (mt_rand(1, 50) === 1) {
            $this->db->table(self::TABLE)->where('served_at', '<', $now->copy()->subDays(self::KEEP_DAYS))->delete();
        }
    }
}
