<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\DB;

class MarketingPublishedPostHistory
{
    // One entry per channel delivery. Bound model input even for high-volume merchants.
    private const SAMPLE_LIMIT = 60;

    public function read(string $merchant, array $platforms): array
    {
        $end = now();
        $query = DB::table('marketing_post_attempts as a')
            ->join('marketing_posts as p', 'p.id', '=', 'a.post_id')
            ->join('marketing_channel_connections as c', 'c.id', '=', 'a.connection_id')
            ->where('p.merchant_key', $merchant)
            ->where('c.merchant_key', $merchant)
            ->whereIn('c.platform', array_map('strtolower', $platforms))
            ->where('a.state', 'published')
            ->whereNotNull('a.receipt')
            ->whereBetween('a.updated_at', [$end->copy()->subDays(30), $end]);

        $total = (clone $query)->count();
        $entries = $query->orderByDesc('a.updated_at')->orderByDesc('a.id')
            ->limit(self::SAMPLE_LIMIT)
            ->get(['a.updated_at', 'c.platform', 'a.receipt->caption as caption'])
            ->map(function ($row) {
                $caption = preg_replace('~https?://\S+~iu', '', (string) $row->caption);
                return [
                    'published_at' => $row->updated_at,
                    'platform' => $row->platform,
                    'caption_excerpt' => mb_substr(trim(preg_replace('/\s+/u', ' ', $caption)), 0, 220),
                ];
            })->all();

        return ['days' => 30, 'total_deliveries' => $total, 'entries' => $entries,
            'more_available' => $total > count($entries)];
    }
}
