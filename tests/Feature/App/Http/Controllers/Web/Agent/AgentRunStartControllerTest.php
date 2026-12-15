<?php

declare(strict_types=1);

use App\Ai\Agents\ChatAgent;
use App\Jobs\RunChatAgentJob;
use App\Models\AgentRun;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Thinkycz\LaravelCore\Support\Typer;

\test('guest cannot start an agent run', function (): void {
    $response = $this->postJson('/agent/runs', [
        'prompt' => 'Hello',
    ]);

    $response->assertStatus(401);
});

\test('authenticated user can start a background run and a job is dispatched', function (): void {
    Queue::fake();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $response = $this->be($user, 'users')->postJson('/agent/runs', [
        'prompt' => 'What time is it?',
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['run_id', 'conversation_id', 'status']);
    $response->assertJsonPath('status', AgentRun::STATUS_QUEUED);

    $conversationId = Typer::assertString($response->json('conversation_id'));
    $runId = Typer::assertString($response->json('run_id'));

    static::assertTrue(Conversation::query()
        ->where('id', $conversationId)
        ->where('user_id', $user->getKey())
        ->exists());

    static::assertTrue(ConversationMessage::query()
        ->where('conversation_id', $conversationId)
        ->where('role', 'user')
        ->where('content', 'What time is it?')
        ->exists());

    static::assertTrue(AgentRun::query()
        ->where('id', $runId)
        ->where('conversation_id', $conversationId)
        ->where('user_id', $user->getKey())
        ->exists());

    Queue::assertPushed(RunChatAgentJob::class);
});

\test('second start in the same conversation returns the active run id with 409', function (): void {
    Queue::fake();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $first = $this->be($user, 'users')->postJson('/agent/runs', [
        'prompt' => 'First prompt',
    ]);
    $first->assertOk();
    $conversationId = Typer::assertString($first->json('conversation_id'));

    // Simulate the run being in flight (the job doesn't run under Queue::fake()).
    AgentRun::query()
        ->where('id', Typer::assertString($first->json('run_id')))
        ->update(['status' => AgentRun::STATUS_RUNNING]);

    $second = $this->be($user, 'users')->postJson('/agent/runs', [
        'prompt' => 'Second prompt',
        'conversation_id' => $conversationId,
    ]);

    $second->assertStatus(409);
    $second->assertJsonPath('run_id', Typer::assertString($first->json('run_id')));
    $second->assertJsonPath('conversation_id', $conversationId);
    $second->assertJsonPath('status', AgentRun::STATUS_RUNNING);
});

\test('two completed runs retain exactly one prompt and reply per turn in order', function (): void {
    ChatAgent::fake(['First answer', 'Next answer']);
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $first = $this->be($user, 'users')->postJson('/agent/runs', ['prompt' => 'First question'])->assertOk();
    $conversation = Typer::assertString($first->json('conversation_id'));
    $this->postJson('/agent/runs', ['prompt' => 'Next question', 'conversation_id' => $conversation])
        ->assertOk()->assertJsonPath('conversation_id', $conversation);

    \expect(AgentRun::query()->pluck('error')->all())->toBe([null, null]);
    $this->get('/conversations/' . $conversation, $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('props.conversation.messages', [
            ['role' => 'user', 'content' => 'First question'],
            ['role' => 'assistant', 'content' => 'First answer'],
            ['role' => 'user', 'content' => 'Next question'],
            ['role' => 'assistant', 'content' => 'Next answer'],
        ]);
    \expect(AgentRun::query()->where('status', AgentRun::STATUS_COMPLETED)->count())->toBe(2);
});

\test('an assistant failure returns a safe localized error without provider details', function (): void {
    ChatAgent::fake(static fn(): never => throw new RuntimeException('private provider details'));
    $user = Typer::assertInstance(UserFactory::new()->createOne(['locale' => 'cs']), User::class);
    $this->be($user, 'users')->postJson('/agent/runs', ['prompt' => 'Hello'])->assertOk();
    $run = AgentRun::query()->sole();
    \expect($run->getStatus())->toBe(AgentRun::STATUS_FAILED)
        ->and($run->getError())->toBe(\__('The assistant could not respond. Please try again.', [], 'cs'));
    $stream = $this->get('/agent/runs/stream?run_id=' . $run->getId())->streamedContent();
    \expect($stream)->toContain('run_failed')->not->toContain('private provider details');
});
