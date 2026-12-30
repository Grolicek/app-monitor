<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Support\Answer;
use App\Models\Workspace;
use App\Modules\Account\Directory\Directory;
use App\Modules\Account\Directory\DirectoryException;
use App\Modules\Account\Directory\DirectoryPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class DirectoryPeopleController
{
    private const int MOST_PEOPLE = 20;

    public function __construct(private Directory $directory) {}

    public function __invoke(Request $request, Workspace $workspace): JsonResponse
    {
        $search = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']])['search'];

        if (! $this->directory->isEnabled()) {
            throw ValidationException::withMessages(['search' => __('This way of signing in is not set up on the server.')]);
        }

        try {
            $people = $this->directory->search($search, self::MOST_PEOPLE);
        } catch (DirectoryException $exception) {
            throw ValidationException::withMessages(['search' => $exception->getMessage()]);
        }

        $memberIds = $workspace->memberships()
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->whereIn('users.directory_id', array_map(fn (DirectoryPerson $person): string => $person->id, $people))
            ->pluck('users.directory_id')
            ->all();

        return Answer::list(array_map(fn (DirectoryPerson $person): array => [
            'username' => $person->username,
            'name' => $person->name,
            'email' => $person->email ?? '',
            'isMember' => in_array($person->id, $memberIds, true),
        ], $people));
    }
}
