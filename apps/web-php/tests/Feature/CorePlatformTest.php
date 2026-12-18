<?php

namespace Tests\Feature;

use App\Contracts\ModerationClientInterface;
use App\DTO\ModerationDecision;
use App\Models\Comment;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CorePlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_registration_always_assigns_viewer_role(): void
    {
        $this->post(route('register'), [
            'name' => 'New Member',
            'email' => 'new-member@example.com',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'role' => 'admin',
        ])->assertRedirect(route('streams.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'new-member@example.com',
            'role' => 'viewer',
        ]);
    }

    public function test_whitespace_only_comments_are_rejected(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'whitespace-only')
            ->postJson(route('streams.comments.store', $stream), ['body' => " \n\t"])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertDatabaseCount('comments', 0);
    }

    public function test_comment_retries_are_idempotent(): void
    {
        $this->fakeModerationService();

        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'retry-key-1')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'Hello livestream'])
            ->assertCreated()
            ->assertJsonPath('comment.status', 'published')
            ->assertJsonPath('duplicate', false);

        $this->withHeader('Idempotency-Key', 'retry-key-1')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'Hello livestream'])
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('comments', 1);
    }

    public function test_spam_pattern_is_held_for_moderation(): void
    {
        $this->fakeModerationService();

        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'spam-pattern-comment')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'free money click here'])
            ->assertCreated()
            ->assertJsonPath('comment.status', 'pending_review');

        $this->assertDatabaseHas('comments', [
            'idempotency_key' => 'spam-pattern-comment',
            'status' => 'pending_review',
            'moderation_source' => 'ai',
        ]);
    }

    public function test_pending_comments_are_private_and_can_be_moderated(): void
    {
        $author = User::factory()->create(['role' => 'viewer']);
        $otherViewer = User::factory()->create(['role' => 'viewer']);
        $moderator = User::factory()->create(['role' => 'moderator']);
        $stream = $this->stream($author);
        $comment = Comment::create([
            'stream_id' => $stream->id,
            'user_id' => $author->id,
            'body' => 'Only its author can see the review notice',
            'status' => 'pending_review',
            'moderation_source' => 'fallback_pending',
            'idempotency_key' => 'private-pending-comment',
        ]);

        $this->actingAs($otherViewer)
            ->get(route('streams.show', $stream))
            ->assertDontSee('Only its author can see the review notice')
            ->assertDontSee('Đang chờ kiểm duyệt');

        $this->actingAs($author)
            ->get(route('streams.show', $stream))
            ->assertSee('Đang chờ kiểm duyệt')
            ->assertDontSee('Only its author can see the review notice');

        $this->actingAs($otherViewer)
            ->patch(route('moderation.comments.update', [$comment, 'approve']))
            ->assertForbidden();

        $this->actingAs($moderator)
            ->patch(route('moderation.comments.update', [$comment, 'approve']), ['reason' => 'Reviewed'])
            ->assertRedirect();

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'status' => 'published',
            'moderation_source' => 'manual',
        ]);
        $this->assertDatabaseHas('moderation_logs', [
            'comment_id' => $comment->id,
            'actor_id' => $moderator->id,
            'action' => 'approve',
            'old_status' => 'pending_review',
            'new_status' => 'published',
            'new_reason' => 'Reviewed',
        ]);

        $this->actingAs($moderator)
            ->patch(route('moderation.comments.update', [$comment, 'hide']))
            ->assertRedirect();
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'status' => 'hidden']);

        $this->actingAs($moderator)
            ->patch(route('moderation.comments.update', [$comment, 'restore']))
            ->assertRedirect();
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'status' => 'published']);
        $this->assertDatabaseCount('moderation_logs', 3);
    }

    public function test_moderation_client_failures_leave_comments_pending(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);
        $this->app->instance(ModerationClientInterface::class, new class implements ModerationClientInterface
        {
            public function moderate(array $payload): ModerationDecision
            {
                throw new \RuntimeException('AI service unavailable');
            }
        });

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'moderation-timeout')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'A safe comment'])
            ->assertCreated()
            ->assertJsonPath('comment.status', 'pending_review');

        $this->assertDatabaseHas('comments', [
            'idempotency_key' => 'moderation-timeout',
            'status' => 'pending_review',
            'moderation_source' => 'fallback_pending',
        ]);
    }

    public function test_http_moderation_client_publishes_a_valid_decision(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/v1/moderate' => Http::response([
                'status' => 'published',
                'spam_score' => 0.08,
                'reason' => null,
            ], 200),
        ]);

        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'http-moderation-published')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'A safe comment'])
            ->assertCreated()
            ->assertJsonPath('comment.status', 'published');

        Http::assertSent(fn ($request): bool => $request->url() === 'http://127.0.0.1:8001/v1/moderate'
            && $request['text'] === 'A safe comment'
            && $request['threshold'] === (float) $stream->spam_threshold);

        $this->assertDatabaseHas('comments', [
            'idempotency_key' => 'http-moderation-published',
            'status' => 'published',
            'moderation_source' => 'ai',
        ]);
    }

    public function test_http_moderation_invalid_response_fails_closed(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/v1/moderate' => Http::response([
                'status' => 'not-a-status',
                'spam_score' => 2.5,
                'reason' => 'Simulated invalid response',
            ], 200),
        ]);

        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);

        $this->actingAs($viewer)
            ->withHeader('Idempotency-Key', 'http-moderation-invalid')
            ->postJson(route('streams.comments.store', $stream), ['body' => 'A safe comment'])
            ->assertCreated()
            ->assertJsonPath('comment.status', 'pending_review');

        $this->assertDatabaseHas('comments', [
            'idempotency_key' => 'http-moderation-invalid',
            'status' => 'pending_review',
            'moderation_source' => 'fallback_pending',
        ]);
    }

    public function test_published_comment_text_is_escaped_in_the_blade_feed(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $stream = $this->stream($viewer);
        Comment::create([
            'stream_id' => $stream->id,
            'user_id' => $viewer->id,
            'body' => '<script>alert("xss")</script>',
            'status' => 'published',
            'moderation_source' => 'manual',
            'idempotency_key' => 'xss-safe-comment',
        ]);

        $this->get(route('streams.show', $stream))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_streamer_cannot_edit_another_stream(): void
    {
        $owner = User::factory()->create(['role' => 'streamer']);
        $otherStreamer = User::factory()->create(['role' => 'streamer']);
        $stream = $this->stream($owner);

        $this->actingAs($otherStreamer)
            ->put(route('streams.update', $stream), [
                'title' => 'Unauthorized update',
                'stream_source_url' => 'https://example.com/video.mp4',
                'is_live' => '1',
                'spam_threshold' => '0.60',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('streams', ['id' => $stream->id, 'title' => $stream->title]);
    }

    private function stream(User $owner): Stream
    {
        return Stream::create([
            'owner_id' => $owner->id,
            'title' => 'Test stream',
            'stream_source_url' => 'https://example.com/video.mp4',
            'is_live' => true,
            'spam_threshold' => 0.60,
        ]);
    }

    private function fakeModerationService(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/v1/moderate' => function ($request) {
                $text = mb_strtolower($request['text']);
                $isSpam = str_contains($text, 'free money')
                    || str_contains($text, 'crypto giveaway')
                    || str_contains($text, 'click here')
                    || preg_match('/(?:https?:\/\/\S+\s*){2,}/u', $text) === 1;
                $spamScore = $isSpam ? 0.92 : 0.05;

                return Http::response([
                    'status' => $spamScore >= $request['threshold'] ? 'pending_review' : 'published',
                    'spam_score' => $spamScore,
                    'reason' => $isSpam ? 'Mock moderation detected a spam pattern.' : null,
                ], 200);
            },
        ]);
    }
}
