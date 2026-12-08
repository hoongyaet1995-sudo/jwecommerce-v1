<?php

namespace Tests\Feature;

use App\Models\{MarketingChannelConnection, User};
use App\Services\Marketing\{MarketingChannels, MarketingPostFormats};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

final class MarketingFacebookReelsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = User::factory()->create(['is_admin'=>true, 'is_super_admin'=>true]);
        $this->actingAs($owner);
        config(['marketing.post_queue_enabled'=>false, 'marketing.social_publishing_enabled'=>true,
            'marketing.external_video_publishing_enabled'=>false, 'marketing.facebook_reels_enabled'=>true, 'marketing.facebook_reels_publishing_enabled'=>true,
            'services.facebook.client_id'=>'fb-fixture', 'services.facebook.client_secret'=>'app-fixture',
            'services.facebook.graph_version'=>'v25.0']);
        Http::preventStrayRequests();
        Storage::fake('local');
        $media = (string) Str::uuid();
        $bytes = 'mock-video-bytes';
        Storage::disk('local')->put('facebook-fixture.mp4', $bytes);
        DB::table('marketing_post_media')->insert(['id'=>$media,'user_id'=>$owner->id,'title'=>'Fixture MP4',
            'path'=>'facebook-fixture.mp4','sha256'=>hash('sha256', $bytes),'bytes'=>strlen($bytes),'seconds'=>28,
            'created_at'=>now(),'updated_at'=>now()]);
        $page = MarketingChannelConnection::create(['merchant_key'=>app(MarketingChannels::class)->merchant(),
            'platform'=>'facebook','provider_account_id'=>'123456','app_id'=>'fb-fixture','name'=>'Fixture Page',
            'access_token'=>'PAGE-TOKEN-FIXTURE','permissions'=>['pages_show_list','pages_read_engagement','pages_manage_posts'],
            'tasks'=>['CREATE_CONTENT'],'authorized_by'=>$owner->id,'state'=>'connected','expires_at'=>now()->addHour()]);
        return ['id'=>(string) Str::uuid(),'version'=>0,'title'=>'Facebook Reel','copy'=>'Visit https://www.jwaistudio.online/',
            'targets'=>[$page->id],'copies'=>[],'options'=>[$page->id=>['privacy'=>'public','synthetic'=>true]],'asset'=>'upload:'.$media,'type'=>'Reel','tz'=>'Asia/Kuala_Lumpur'];
    }

    public function test_facebook_reel_format_is_off_when_flag_is_off(): void
    {
        config(['marketing.facebook_reels_enabled'=>false]);
        $this->assertFalse(MarketingPostFormats::supports('facebook','Reel','video'));
        $this->assertTrue(MarketingPostFormats::supports('facebook','Post','image'));
    }

    public function test_can_save_and_reopen_facebook_reel_without_contacting_meta(): void
    {
        $post = $this->fixture();
        $this->getJson('/admin/marketing/posts/data')->assertOk()->assertJsonPath('formats.facebook.Reel.0','video');
        $this->postJson('/admin/marketing/posts/data/draft',$post)->assertOk()->assertJsonPath('post.status','Draft');
        $this->getJson('/admin/marketing/posts/data')->assertOk()->assertJsonPath('posts.0.type','Reel');
        Http::assertNothingSent();
    }

    public function test_draft_mode_cannot_upload_to_facebook(): void
    {
        $post = $this->fixture();
        config(['marketing.facebook_reels_publishing_enabled'=>false]);
        $this->postJson('/admin/marketing/posts/data/publish',$post)->assertStatus(423);
        Http::assertNothingSent();
    }

    public function test_mp4_upload_and_reopen_as_facebook_draft(): void
    {
        $post = $this->fixture();
        config(['marketing.facebook_reels_publishing_enabled'=>false]);
        $atom = fn ($type, $body) => pack('N', strlen($body)+8).$type.$body;
        $mp4 = $atom('ftyp','isom'.str_repeat("\0",4))
            .$atom('moov',$atom('mvhd',str_repeat("\0",12).pack('NN',1000,28000))
                .$atom('trak',$atom('mdia',$atom('hdlr',str_repeat("\0",8).'vide'))));
        $upload = $this->post('/admin/marketing/posts/upload',
            ['file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('trial.mp4',$mp4)],
            ['Accept'=>'application/json'])->assertOk()->assertJsonPath('asset.seconds',28);
        $post['asset'] = $upload->json('asset.id');
        $this->postJson('/admin/marketing/posts/data/draft',$post)->assertOk()->assertJsonPath('post.asset',$post['asset']);
        $this->get('/admin/marketing/posts/media/'.$post['asset'])->assertOk()->assertHeader('Content-Type','video/mp4');
        Http::assertNothingSent();
    }

    public function test_uncertain_facebook_finish_queries_known_video_without_repeating_upload(): void
    {
        $post = $this->fixture();
        Http::fake(function ($request) {
            if ($request->method()==='GET') {
                return Http::response(['status'=>['video_status'=>'ready',
                    'publishing_phase'=>['status'=>'completed','publish_status'=>'published']]]);
            }
            if (str_starts_with($request->url(),'https://rupload.facebook.com/')) {
                return Http::response(['success'=>true]);
            }
            if ($request['upload_phase']==='start') {
                return Http::response(['video_id'=>'654321','upload_url'=>'https://rupload.facebook.com/video-upload/654321']);
            }
            throw new \Illuminate\Http\Client\ConnectionException('Simulated timeout after finish');
        });
        $response = $this->postJson('/admin/marketing/posts/data/publish',$post)->assertOk()
            ->assertJsonPath('post.status','Needs attention')->assertJsonPath('post.outcomes.'.$post['targets'][0].'.reason','unknown');
        $receipt = json_decode(DB::table('marketing_post_attempts')->where('post_id', $post['id'])->value('receipt'), true);
        $this->assertSame('finish_started', $receipt['facebook_delivery_step']);
        $this->assertSame(
            ['init_started', 'video_id_known', 'upload_started', 'upload_accepted', 'finish_started'],
            array_keys($receipt['facebook_delivery_checkpoints'] ?? [])
        );
        $this->assertSame('transport_error', $receipt['facebook_delivery_error']['kind']);
        $post['version'] = $response->json('post.version');
        $this->postJson('/admin/marketing/posts/data/publish',$post)->assertStatus(409);
        $this->postJson('/admin/marketing/posts/data/refresh',['id'=>$post['id'],'version'=>$post['version']])
            ->assertOk()->assertJsonPath('post.status','Published');
        Http::assertSentCount(3); // Start, upload and GET; the throwing finish is not recorded.
    }

    public static function facebookReceiptFailures(): array
    {
        return [
            ['bad_url', 'video_id_known', 'unexpected_upload_url', null, null],
            ['timeout', 'upload_started', 'transport_error', null, null],
            ['unacknowledged', 'upload_started', 'upload_unconfirmed', 200, null],
            ['reject', 'upload_started', 'provider_response_error', 400, 6000],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('facebookReceiptFailures')]
    public function test_facebook_reel_receipt_retains_a_safe_diagnostic_without_restarting_delivery(
        string $case, string $checkpoint, string $category, ?int $httpStatus, ?int $providerCode
    ): void {
        $post = $this->fixture();

        Http::fake(function ($request) use ($case) {
            if ($request->method() === 'GET') {
                return Http::response(['status'=>['video_status'=>'uploading']]);
            }
            if (str_starts_with($request->url(), 'https://rupload.facebook.com/')) {
                return match ($case) {
                    'timeout' => throw new \Illuminate\Http\Client\ConnectionException('sensitive-fixture'),
                    'unacknowledged' => Http::response(['success'=>false, 'message'=>'sensitive-fixture']),
                    default => Http::response(['error'=>['code'=>6000, 'message'=>'sensitive-fixture']], 400),
                };
            }
            $this->assertSame('start', $request['upload_phase']);
            return Http::response(['video_id'=>'654321','upload_url'=>$case === 'bad_url'
                ? 'https://untrusted.example/sensitive-fixture' : 'https://rupload.facebook.com/video-upload/654321']);
        });
        $response = $this->postJson('/admin/marketing/posts/data/publish', $post)
            ->assertOk()->assertJsonPath('post.status','Needs attention');
        $getReceipt = fn () => json_decode(DB::table('marketing_post_attempts')
            ->where('post_id', $post['id'])->value('receipt'), true);
        $receipt = $getReceipt();
        $this->assertSame($checkpoint, $receipt['facebook_delivery_step'] ?? null);
        $this->assertSame($category, $receipt['facebook_delivery_error']['kind'] ?? null);
        $this->assertSame($httpStatus, $receipt['facebook_delivery_error']['http_status'] ?? null);
        $this->assertSame($providerCode, $receipt['facebook_delivery_error']['provider_code'] ?? null);
        $this->assertStringNotContainsString('sensitive-fixture', json_encode($receipt));
        $this->assertStringNotContainsString('PAGE-TOKEN-FIXTURE', json_encode($receipt));

        if ($case === 'reject') {
            Http::assertSentCount(2); // Provider definitively rejected the upload; no finish or automatic retry.
            return;
        }
        $this->postJson('/admin/marketing/posts/data/publish',
            array_replace($post, ['version'=>$response->json('post.version')]))->assertStatus(409);
        if ($case === 'timeout') {
            $this->postJson('/admin/marketing/posts/data/refresh',
                ['id'=>$post['id'], 'version'=>$response->json('post.version')])->assertOk();
            $this->assertSame($receipt['facebook_delivery_error'], $getReceipt()['facebook_delivery_error']);
            Http::assertSentCount(3); // Start, read-only recovery check, and explicit refresh.
        }
    }

    public static function reelTransferRecovery(): array
    {
        return [
            'partial'=>[['status'=>'in_progress','bytes_transfered'=>5,'source_file_size'=>16], 5, true],
            'not started'=>[['status'=>'not_started'], 0, true],
            'allocated with no transfer'=>[['status'=>'in_progress'], 0, true],
            'already complete'=>[['status'=>'complete','bytes_transfered'=>16], null, true],
            'wrong size'=>[['status'=>'in_progress','bytes_transfered'=>5,'source_file_size'=>20], null, false],
            'unknown offset'=>[['status'=>'in_progress','source_file_size'=>16], null, false],
            'other page'=>[['status'=>'in_progress','bytes_transfered'=>5], null, false, '999999'],
            'already publishing'=>[['status'=>'complete','bytes_transfered'=>16], null, false, '123456', 'in_progress'],
            'second transport failure'=>[['status'=>'in_progress','bytes_transfered'=>5], 5, false, '123456', 'not_started', true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reelTransferRecovery')]
    public function test_facebook_transfer_recovers_only_the_same_video_from_confirmed_status(
        array $upload, ?int $resumeOffset, bool $finish, string $pageId = '123456', string $publishing = 'not_started', bool $breakResume = false
    ): void {
        $post = $this->fixture();
        $steps = [];
        $attemptedUpload = false;
        Http::fake(function ($request) use ($upload, $resumeOffset, $pageId, $publishing, $breakResume, &$steps, &$attemptedUpload) {
            if (str_starts_with($request->url(), 'https://rupload.facebook.com/')) {
                $this->assertSame('https://rupload.facebook.com/video-upload/v25.0/654321', $request->url());
                if (!$attemptedUpload) {
                    $attemptedUpload = true;
                    $steps[] = 'upload';
                    throw new \Illuminate\Http\Client\ConnectionException('Simulated loss of upload response');
                }
                $steps[] = 'resume';
                $this->assertSame([(string)$resumeOffset], $request->header('offset'));
                $this->assertSame(['16'], $request->header('file_size'));
                $this->assertSame(substr('mock-video-bytes', $resumeOffset), $request->body());
                if ($breakResume) {
                    throw new \Illuminate\Http\Client\ConnectionException('Simulated loss of resumed response');
                }
                return Http::response(['success'=>true]);
            }
            if ($request->method() === 'GET') {
                $this->assertStringContainsString('/654321?', $request->url());
                if (in_array('finish', $steps, true)) {
                    $steps[] = 'published_status';
                    return Http::response(['status'=>['video_status'=>'ready',
                        'publishing_phase'=>['status'=>'complete','publish_status'=>'published']]]);
                }
                $steps[] = 'recover_status';
                return Http::response(['from'=>['id'=>$pageId],'status'=>['video_status'=>($upload['status']==='complete'?'upload_complete':'uploading'),
                    'uploading_phase'=>$upload, 'processing_phase'=>['status'=>'not_started'],
                    'publishing_phase'=>['status'=>$publishing]]]);
            }
            $steps[] = $request['upload_phase'];
            if ($request['upload_phase']==='start') {
                return Http::response(['video_id'=>'654321','upload_url'=>'https://rupload.facebook.com/video-upload/v25.0/654321']);
            }
            $this->assertSame('654321', $request['video_id']);
            $this->assertSame('PUBLISHED', $request['video_state']);
            $this->assertTrue($request['is_ai_generated']);
            return Http::response(['success'=>true]);
        });
        $this->postJson('/admin/marketing/posts/data/publish', $post)->assertOk()
            ->assertJsonPath('post.status', $finish ? 'Published' : 'Needs attention');
        $expected = ['start','upload','recover_status'];
        if ($resumeOffset !== null) {
            $expected[] = 'resume';
        }
        if ($finish) {
            array_push($expected, 'finish', 'published_status');
        }
        $this->assertSame($expected, $steps);
        $this->assertSame(1, DB::table('marketing_post_attempts')->where('post_id', $post['id'])->count());
    }

    public function test_facebook_reel_requires_explicit_ai_disclosure(): void
    {
        $post = $this->fixture();
        unset($post['options'][$post['targets'][0]]['synthetic']);
        $this->postJson('/admin/marketing/posts/data/publish',$post)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_meta_reel_requires_processing_confirmation_and_never_uploads_twice(): void
    {
        $post = $this->fixture();
        $statusChecks = 0;
        Http::fake(function ($request) use (&$statusChecks) {
            if (str_contains($request->url(), '/123456/video_reels')) {
                if ($request['upload_phase'] === 'start') {
                    return Http::response(['video_id'=>'654321','upload_url'=>'https://rupload.facebook.com/video-upload/v25.0/654321']);
                }
                $this->assertSame('PUBLISHED', $request['video_state']);
                $this->assertSame('654321', $request['video_id']);
                $this->assertTrue($request['is_ai_generated']);
                return Http::response(['success'=>true]);
            }
            if (str_starts_with($request->url(), 'https://rupload.facebook.com/')) {
                $this->assertTrue($request->hasHeader('Authorization','OAuth PAGE-TOKEN-FIXTURE'));
                $this->assertSame('mock-video-bytes',$request->body());
                return Http::response(['success'=>true]);
            }
            $this->assertSame('GET',$request->method());
            $this->assertStringContainsString('/654321?',$request->url());
            return Http::response(['status'=>['video_status'=>++$statusChecks===1?'processing':'ready',
                'publishing_phase'=>['status'=>$statusChecks===1?'in_progress':'complete','publish_status'=>$statusChecks===1?null:'published']]]);
        });
        $response = $this->postJson('/admin/marketing/posts/data/publish',$post)->assertOk()
            ->assertJsonPath('post.status','Publishing')->assertDontSee('PAGE-TOKEN-FIXTURE');
        $this->postJson('/admin/marketing/posts/data/refresh',['id'=>$post['id'],'version'=>$response->json('post.version')])
            ->assertOk()->assertJsonPath('post.status','Published');
        Http::assertSentCount(5);
    }
}