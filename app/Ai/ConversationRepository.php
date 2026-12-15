<?php

declare(strict_types=1);

namespace App\Ai;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Typer;

class ConversationRepository
{
    /**
     * Maximum number of conversations surfaced in the sidebar payload.
     */
    public const int SIDEBAR_LIMIT = 50;

    /**
     * Create a conversation owned by the given user.
     */
    public function createForUser(User $user, string $message): Conversation
    {
        return Conversation::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $this->userId($user),
            'title' => Str::limit($message, 35),
        ]);
    }

    /**
     * Resolve the most recently updated conversations for the sidebar.
     *
     * @return list<array{id: string, title: string, updated_at: string|null}>
     */
    public function recentForSidebar(User $user, int $limit = self::SIDEBAR_LIMIT): array
    {
        $payload = [];

        foreach ($user->conversations()->select(['id', 'title', 'updated_at'])->limit($limit)->get() as $conversation) {
            $updatedAt = $conversation->getAttribute('updated_at');

            $payload[] = [
                'id' => $this->conversationId($conversation),
                'title' => $this->title($conversation),
                'updated_at' => $updatedAt === null ? null : $this->serializeTimestamp($updatedAt),
            ];
        }

        return $payload;
    }

    /**
     * Find a conversation that belongs to the given user.
     */
    public function findOwned(string $id, User $user): Conversation|null
    {
        $conversation = Conversation::find($id);

        if ($conversation === null) {
            return null;
        }

        if ($this->userId($user) !== Typer::assertNullableInt($conversation->getAttribute('user_id'))) {
            return null;
        }

        return $conversation;
    }

    /**
     * Delete a conversation and its stored messages.
     */
    public function delete(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation): void {
            DB::table($this->messagesTable())
                ->where('conversation_id', $this->conversationId($conversation))
                ->delete();

            $conversation->delete();
        });
    }

    /**
     * Delete the conversation only when no messages were persisted.
     */
    public function deleteIfEmpty(Conversation $conversation): void
    {
        if ($this->hasMessages($conversation)) {
            return;
        }

        $this->delete($conversation);
    }

    /**
     * Read the latest owned turns in display order, excluding the current prompt when streaming.
     *
     * @return list<Message>
     */
    public function history(User $user, string $conversationId, string|null $excludeMessageId = null): array
    {
        $query = ConversationMessage::query()->where('user_id', $user->getKey())->where('conversation_id', $conversationId);
        if ($excludeMessageId !== null) {
            $query->whereKeyNot($excludeMessageId);
        }

        $messages = [];
        foreach ($query->latest()->latest('id')->limit(100)->get()->reverse() as $row) {
            $messages[] = new Message(
                Typer::assertString($row->getAttribute('role')),
                Typer::assertNullableString($row->getAttribute('content')),
            );
        }

        return $messages;
    }

    /**
     * Serialize a conversation for the dashboard page.
     *
     * @param iterable<Message> $messages
     *
     * @return array{id: string, title: string, messages: array<int, array{role: string, content: string|null}>}
     */
    public function dashboardPayload(Conversation $conversation, iterable $messages): array
    {
        return [
            'id' => $this->conversationId($conversation),
            'title' => $this->title($conversation),
            'messages' => $this->messagesPayload($messages),
        ];
    }

    /**
     * Resolve the conversation identifier.
     */
    public function conversationId(Conversation $conversation): string
    {
        return Typer::assertString($conversation->getKey());
    }

    /**
     * Resolve the configured messages table name.
     */
    public function messagesTable(): string
    {
        return Config::inject()->parseNullableString('ai.conversations.tables.messages') ?? 'agent_conversation_messages';
    }

    /**
     * Determine whether the conversation has persisted messages.
     */
    private function hasMessages(Conversation $conversation): bool
    {
        return DB::table($this->messagesTable())
            ->where('conversation_id', $this->conversationId($conversation))
            ->exists();
    }

    /**
     * Serialize messages for the dashboard page.
     *
     * @param iterable<Message> $messages
     *
     * @return array<int, array{role: string, content: string|null}>
     */
    private function messagesPayload(iterable $messages): array
    {
        $payload = [];

        foreach ($messages as $message) {
            $payload[] = [
                'role' => $message->role->value,
                'content' => Typer::assertNullableString($message->content),
            ];
        }

        return $payload;
    }

    /**
     * Resolve the conversation title.
     */
    private function title(Conversation $conversation): string
    {
        return Typer::assertString($conversation->getAttribute('title'));
    }

    /**
     * Resolve the user identifier used by the AI SDK conversation store.
     */
    private function userId(User $user): int
    {
        return Typer::assertInt($user->getKey());
    }

    /**
     * Serialize a timestamp attribute to its JSON representation.
     *
     * Eloquent casts `updated_at` to a Carbon instance; the sidebar payload
     * expects the same string form the model's `toArray()` would emit.
     */
    private function serializeTimestamp(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        return Typer::assertString(Typer::assertInstance($value, Carbon::class)->toJSON());
    }
}
