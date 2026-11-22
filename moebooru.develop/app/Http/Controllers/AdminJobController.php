<?php

namespace App\Http\Controllers;

use App\Http\Resources\JsonApi\JobTaskResource;
use App\Models\JobTask;
use App\Support\Inertia\PaginationProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Задачи очереди (AI-Фаза 7.11, props `Admin/Jobs/Index` — docs/props-contract.md).
 *
 * Доступ — `jobs.view`. Реальное время: канал `admin.dashboard`, событие
 * `JobFailed` (ADR-0021); продюсер — `JobFailureReporter`, уже отправляет.
 * Retry/cancel (`jobs.retry`/`jobs.cancel`) — действия Фазы 6/8, кнопок пока нет.
 */
final class AdminJobController extends Controller
{
    private const PER_PAGE = 40;

    public function index(Request $request): Response
    {
        $user = $request->user();

        // `jobs.view` есть и у обычных пользователей (свои задачи), поэтому
        // общий список задач очереди — только стаффу.
        abort_unless($user?->can('jobs.view') && $user->hasAnyRole(['moderator', 'admin']), 403);

        $status = (string) $request->query('status', '');

        $jobs = JobTask::query()
            ->with('user')
            ->when($status !== '', fn (Builder $builder): Builder => $builder->where('status', $status))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/jobs/Index', [
            'jobs' => PaginationProps::wrap($jobs, JobTaskResource::class),
            'filters' => ['status' => $status],
            // Значения статусов берём из данных, чтобы не выдумывать константы.
            'statuses' => JobTask::query()
                ->select('status')
                ->distinct()
                ->orderBy('status')
                ->pluck('status')
                ->map(static fn (mixed $value): string => (string) $value)
                ->values()
                ->all(),
            'can' => [
                'retry' => (bool) $request->user()?->can('jobs.retry'),
                'cancel' => (bool) $request->user()?->can('jobs.cancel'),
            ],
        ]);
    }

    public function show(Request $request, JobTask $task): Response
    {
        $user = $request->user();

        abort_unless($user?->can('jobs.view') && $user->hasAnyRole(['moderator', 'admin']), 403);

        $task->load('user');

        return Inertia::render('admin/jobs/Show', [
            'job' => (new JobTaskResource($task))->resolve(),
            'can' => [
                'retry' => (bool) $user->can('jobs.retry'),
                'cancel' => (bool) $user->can('jobs.cancel'),
            ],
        ]);
    }
}
