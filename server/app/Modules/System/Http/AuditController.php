<?php

declare(strict_types=1);

namespace App\Modules\System\Http;

use App\Http\Api\Support\Answer;
use App\Http\Api\Support\Cursor;
use App\Http\Api\Support\Format;
use App\Http\Api\Support\Page;
use App\Models\AuditEntry;
use App\Models\Membership;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditController
{
    private const int PAGE_SIZE = 50;

    public function system(Request $request): JsonResponse
    {
        return $this->page($request, AuditEntry::query());
    }

    public function workspace(Request $request, Workspace $workspace): JsonResponse
    {
        $entries = AuditEntry::query()->where('workspace_id', $workspace->id);

        if ($request->filled('member')) {
            $userId = Membership::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($request->integer('member'))
                ->value('user_id');
            abort_if($userId === null, 404);

            $entries->where(fn (Builder $about) => $about->where('person_id', $userId)->orWhere('actor_id', $userId));
        }

        return $this->page($request, $entries);
    }

    /** @param  Builder<AuditEntry>  $entries */
    private function page(Request $request, Builder $entries): JsonResponse
    {
        $position = Cursor::decode($request->query('cursor'), ['/^\d{1,18}$/']);

        if ($position !== null) {
            $entries->where('id', '<', (int) $position[0]);
        }

        $rows = array_values($entries->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get()->all());
        $page = Page::cut($rows, self::PAGE_SIZE, fn (AuditEntry $entry): string => Cursor::encode([$entry->id]));

        return Answer::list(array_map($this->entry(...), $page->rows), $page->nextCursor);
    }

    /** @return array<string, mixed> */
    private function entry(AuditEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'action' => $entry->action,
            'actor' => $entry->actor_name === null ? null : ['id' => $entry->actor_id, 'name' => $entry->actor_name],
            'subject' => $entry->subject_type === null ? null : [
                'type' => $entry->subject_type,
                'id' => ctype_digit((string) $entry->subject_id) ? (int) $entry->subject_id : null,
                'name' => $entry->subject_name,
            ],
            'changes' => $entry->changes,
            'ip' => $entry->ip,
            'createdAt' => Format::time($entry->created_at),
        ];
    }
}
