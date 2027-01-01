<?php

namespace App\Http\Controllers\API;

use App\Enums\Ability;
use App\Enums\ApplicationOutcome;
use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Models\DivisionApplication;
use App\Models\Member;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Kirschbaum\Commentions\Comment;

#[Middleware('auth')]
#[Authorize('recruit', Member::class)]
class DivisionApplicationApiController extends Controller
{
    public function index(Division $division): JsonResponse
    {

        if (! $division->settings()->get('application_required', false)) {
            return response()->json(['applications' => []]);
        }

        $applications = DivisionApplication::where('division_id', $division->id)
            ->with(['user', 'handle'])
            ->withCount('comments')
            ->latest()
            ->get()
            ->map(fn ($app) => [
                'id'               => $app->id,
                'discord_username' => $app->user->discord_username,
                'avatar'           => $app->discordAvatarUrl(),
                'created_at'       => $app->created_at->toIso8601String(),
                'comments_count'   => $app->comments_count,
                'handle'           => $app->handleSummary(),
                'responses'        => collect($app->responses)->map(fn ($response) => [
                    'label' => $response['label'] ?? 'Unknown',
                    'value' => is_array($response['value'] ?? null)
                        ? implode(', ', $response['value'])
                        : ($response['value'] ?: '—'),
                ])->values(),
            ]);

        return response()->json(['applications' => $applications]);
    }

    private function assertBelongsToDivision(Division $division, DivisionApplication $application): void
    {
        abort_if($application->division_id !== $division->id, 403);
    }

    public function show(Division $division, DivisionApplication $application): JsonResponse
    {
        $this->assertBelongsToDivision($division, $application);

        $application->load(['user', 'handle', 'comments.author.member']);

        return response()->json([
            'application' => [
                'id'               => $application->id,
                'discord_id'       => $application->user->discord_id,
                'discord_username' => $application->user->discord_username,
                'avatar'           => $application->discordAvatarUrl(),
                'created_at'       => $application->created_at->toIso8601String(),
                'handle'           => $application->handleSummary(),
                'responses'        => collect($application->responses)->map(fn ($response) => [
                    'label' => $response['label'] ?? 'Unknown',
                    'value' => is_array($response['value'] ?? null)
                        ? implode(', ', $response['value'])
                        : ($response['value'] ?: '—'),
                ])->values(),
                'comments' => $application->comments->map(fn ($comment) => [
                    'id'   => $comment->id,
                    'body' => $comment->body,
                    'user' => $comment->author ? [
                        'id'     => $comment->author->id,
                        'name'   => $comment->author->member?->present()->rankName() ?? $comment->author->name,
                        'avatar' => $comment->author->member?->getDiscordAvatarUrl(),
                    ] : null,
                    'created_at' => $comment->created_at->toIso8601String(),
                ]),
            ],
        ]);
    }

    public function destroy(Division $division, DivisionApplication $application, #[CurrentUser] User $user): JsonResponse
    {
        $this->assertBelongsToDivision($division, $application);

        if (! $user->can(Ability::DeleteApplications)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $application->close(ApplicationOutcome::Removed);

        return response()->json(['message' => 'Application deleted']);
    }

    public function addComment(Request $request, Division $division, DivisionApplication $application, #[CurrentUser] User $user): JsonResponse
    {
        $this->assertBelongsToDivision($division, $application);

        $validated = $request->validate([
            'body' => 'required|string|min:5',
        ]);

        $comment = $application->comment($validated['body'], $user);

        $comment->load('author.member');

        return response()->json([
            'comment' => [
                'id'   => $comment->id,
                'body' => $comment->body,
                'user' => [
                    'id'     => $comment->author->id,
                    'name'   => $comment->author->member?->present()->rankName() ?? $comment->author->name,
                    'avatar' => $comment->author->member?->getDiscordAvatarUrl(),
                ],
                'created_at' => $comment->created_at->toIso8601String(),
            ],
            'message' => 'Comment added',
        ], 201);
    }

    public function deleteComment(Division $division, DivisionApplication $application, Comment $comment): JsonResponse
    {
        $this->assertBelongsToDivision($division, $application);

        if ((int) $comment->author_id !== (int) auth()->id()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $comment->delete();

        return response()->json(['message' => 'Comment deleted']);
    }
}
