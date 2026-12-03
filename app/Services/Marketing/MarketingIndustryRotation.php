<?php
namespace App\Services\Marketing;

use App\Models\{MarketingChannelConnection, MarketingPost, MarketingPostAutomation};
use Illuminate\Validation\ValidationException;

final class MarketingIndustryRotation
{
    public const SECTORS = ['Cosmetics', 'Fashion', 'Footwear', 'Home & living'];



    public static function sector(int $turn): string
    {
        return self::SECTORS[$turn % count(self::SECTORS)];
    }



    public static function checkPost(MarketingPost $post, string $caption, array $assets): void
    {
        if (!$post->industry_rule_id) return;
        $rule = MarketingPostAutomation::findOrFail($post->industry_rule_id);
        $turn = (int) $post->industry_turn;
        $review = $post->industry_approved_assets ?? [];
        if ((int) $rule->industry_turn !== $turn || !$assets || $assets !== ($review['assets'] ?? null) || hash('sha256', $caption) !== ($review['caption_hash'] ?? null)) {
            throw ValidationException::withMessages(['publishing' => 'Keep this draft for review. The approved caption and artwork must match the current industry: '.self::sector((int) $rule->industry_turn).'.']);
        }
    }

    public static function published(MarketingPost $post, string $connectionId): void
    {
        if (!$post->industry_rule_id || !MarketingChannelConnection::whereKey($connectionId)->where('platform', 'facebook')->exists()) return;
        MarketingPostAutomation::whereKey($post->industry_rule_id)->where('industry_turn', $post->industry_turn)->increment('industry_turn');
    }
}
