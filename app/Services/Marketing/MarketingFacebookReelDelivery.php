<?php

namespace App\Services\Marketing;

use App\Models\MarketingChannelConnection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class MarketingFacebookReelDelivery
{
    public static function enabled(): bool
    {
        return config('marketing.facebook_reels_enabled', false)
            && config('marketing.facebook_reels_publishing_enabled', false)
            && config('marketing.social_publishing_enabled', false);
    }

    public function options(array $input, int $seconds): array
    {
        if (!self::enabled()) {
            abort(423, 'Facebook Reels publishing is disabled. Your draft is retained.');
        }
        if (($input['privacy'] ?? null) !== 'public' || !is_bool($input['synthetic'] ?? null)) {
            throw ValidationException::withMessages(['publishing'=>'Confirm Public visibility and AI disclosure for Facebook Reels.']);
        }
        if ($seconds < 3 || $seconds > 90) {
            throw ValidationException::withMessages(['publishing'=>'Facebook Reels requires a vertical MP4 from 3 to 90 seconds.']);
        }
        return ['privacy'=>'public', 'synthetic'=>$input['synthetic']];
    }

    private function response(Response $response, array &$receipt, bool $delivery = false): array
    {
        $data = $response->json();
        if ($response->successful() && is_array($data) && !isset($data['error'])) {
            return $data;
        }
        $code = (int) ($data['error']['code'] ?? 0);
        $receipt['failure_code'] = $code ? (string) $code : (string) $response->status();
        if ($delivery) {
            $receipt['facebook_delivery_error'] = array_filter([
                'kind'=>'provider_response_error',
                'http_status'=>$response->status(),
                'provider_code'=>$code > 0 ? $code : null,
            ], fn ($value) => $value !== null);
        }
        if (in_array($code, [190, 200, 10], true)) {
            throw new \RuntimeException('Facebook authorization rejected', 403);
        }
        if ($code === 100 || $code === 6000) {
            throw new \RuntimeException('Facebook media or input rejected', 422);
        }
        throw new \RuntimeException('Facebook result not confirmed');
    }

    public function advance(MarketingChannelConnection $page, array &$receipt, string $file, bool $initial, callable $checkpoint): string
    {
        abort_unless(self::enabled(), 423, 'Facebook Reels publishing is disabled.');
        // Keep Meta credentials server-side and never follow third-party redirects.
        $version = (string) config('services.facebook.graph_version', 'v25.0');
        if (!preg_match('/^v[0-9]+\.[0-9]+$/D', $version) || !ctype_digit((string) $page->provider_account_id)) {
            throw new \RuntimeException('Invalid Facebook endpoint configuration', 422);
        }
        $root = 'https://graph.facebook.com/'.$version.'/';
        $edge = $root.$page->provider_account_id.'/video_reels';
        $proof = ['appsecret_proof'=>hash_hmac('sha256', $page->access_token, (string) config('services.facebook.client_secret'))];
        $graph = fn () => Http::acceptJson()->withToken($page->access_token)->connectTimeout(8)->timeout(25)->withoutRedirecting();
        if ($initial) {
            $checkpoint('init_started');
            $startResponse = $graph()->post($edge, $proof+['upload_phase'=>'start']);
            $start = $this->response($startResponse, $receipt, true);
            $id = (string) ($start['video_id'] ?? '');
            if (!ctype_digit($id)) {
                $receipt['facebook_delivery_error'] = ['kind'=>'missing_video_id', 'http_status'=>$startResponse->status()];
                throw new \RuntimeException('Facebook did not confirm an upload session');
            }
            $receipt['video_id'] = $id;
            $checkpoint('video_id_known');
            $upload = (string) ($start['upload_url'] ?? '');
            $prefix = 'https://rupload.facebook.com/video-upload/';
            if ($upload !== $prefix.$id && $upload !== $prefix.$version.'/'.$id) {
                $receipt['facebook_delivery_error'] = ['kind'=>'unexpected_upload_url'];
                throw new \RuntimeException('Facebook upload URL not recognized');
            }
            $checkpoint('upload_started');
            $bytes = file_get_contents($file);
            if ($bytes === false || strlen($bytes) !== $receipt['bytes'] || !hash_equals($receipt['sha256'], hash('sha256', $bytes))) {
                $receipt['facebook_delivery_error'] = ['kind'=>'file_read_or_integrity_error'];
                throw new \RuntimeException('Selected video could not be read', 422);
            }
            $uploadResponse = Http::acceptJson()->withToken($page->access_token, 'OAuth')
                ->withHeaders(['offset'=>'0', 'file_size'=>(string) $receipt['bytes']])
                ->connectTimeout(8)->timeout(90)->withoutRedirecting()
                ->withBody($bytes, 'application/octet-stream')->post($upload);
            $uploaded = $this->response($uploadResponse, $receipt, true);
            if (($uploaded['success'] ?? null) !== true) {
                $receipt['facebook_delivery_error'] = ['kind'=>'upload_unconfirmed', 'http_status'=>$uploadResponse->status()];
                throw new \RuntimeException('Facebook did not confirm the upload');
            }
            $checkpoint('upload_accepted');
            $checkpoint('finish_started');
            $finishResponse = $graph()->post($edge, $proof+[
                'upload_phase'=>'finish', 'video_id'=>$id, 'video_state'=>'PUBLISHED',
                'description'=>$receipt['caption'], 'is_ai_generated'=>$receipt['options']['synthetic'],
            ]);
            $finished = $this->response($finishResponse, $receipt, true);
            if (($finished['success'] ?? null) !== true) {
                $receipt['facebook_delivery_error'] = ['kind'=>'finish_unconfirmed', 'http_status'=>$finishResponse->status()];
                throw new \RuntimeException('Facebook did not confirm the finish request');
            }
            $receipt['finish_accepted'] = true;
            $checkpoint('finish_accepted');
        }

        $id = $receipt['video_id'] ?? '';
        if (!ctype_digit($id)) {
            return 'video_unknown';
        }
        $data = $this->response($graph()->get($root.$id, $proof+['fields'=>'status']), $receipt);
        $status = $data['status'] ?? [];
        $video = $status['video_status'] ?? null;
        $phase = $status['publishing_phase']['status'] ?? null;
        $published = $status['publishing_phase']['publish_status'] ?? null;
        if ($video === 'ready' && in_array($phase, ['complete','completed'], true) && $published === 'published') {
            $receipt['visibility'] = 'public';
            return 'published';
        }
        foreach (['uploading_phase','processing_phase','publishing_phase'] as $name) {
            if (!empty($status[$name]['error']) || !empty($status[$name]['errors']) || ($status[$name]['status'] ?? '') === 'error') {
                return 'failed';
            }
        }
        if (in_array($video, ['error','expired','upload_failed'], true) || $published === 'error') {
            return 'failed';
        }
        return (!empty($receipt['finish_accepted']) || $phase === 'in_progress') ? 'video_waiting' : 'video_unknown';
    }
}