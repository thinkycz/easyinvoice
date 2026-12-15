<?php

declare(strict_types=1);

use App\Ai\AgentRunService;
use App\Models\AgentRun;
use App\Models\AgentRunEvent;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Queue;
use Thinkycz\LaravelCore\Support\Typer;

\test('guest is redirected from the agent run stream', function (): void {
    $response = $this->get('/agent/runs/stream?run_id=any');

    $response->assertRedirect('/login');
});

\test('user cannot stream another users agent run', function (): void {
    Queue::fake();

    $owner = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $other = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $start = $this->be($owner, 'users')->postJson('/agent/runs', [
        'prompt' => 'Mine',
    ]);
    $start->assertOk();
    $runId = Typer::assertString($start->json('run_id'));

    $response = $this->be($other, 'users')->get("/agent/runs/stream?run_id={$runId}");

    $response->assertStatus(404);
});

\test('owner receives a text/event-stream response for the run', function (): void {
    Queue::fake();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $start = $this->be($user, 'users')->postJson('/agent/runs', [
        'prompt' => 'Stream me',
    ]);
    $start->assertOk();
    $runId = Typer::assertString($start->json('run_id'));

    $response = $this->be($user, 'users')->get("/agent/runs/stream?run_id={$runId}");

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');
});

\test('completed streams replay all batches through the terminal event', function (): void {
    Queue::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $runs = new AgentRunService();
    $run = $runs->start($user, 'Long response', null)['run'];
    for ($index = 0; $index < 105; ++$index) {
        $runs->recordEvent($run, AgentRunEvent::TYPE_TEXT_DELTA, ['delta' => (string) $index]);
    }
    $run->forceFill(['status' => AgentRun::STATUS_COMPLETED])->save();
    $runs->recordEvent($run, AgentRunEvent::TYPE_RUN_COMPLETED, []);
    $stream = $this->be($user, 'users')->get('/agent/runs/stream?run_id=' . $run->getId())->streamedContent();
    \expect(\mb_substr_count($stream, '"type":"text_delta"'))->toBe(105);
    \expect($stream)->toContain('"type":"run_completed"')->toEndWith("data: [DONE]\n\n");
});
