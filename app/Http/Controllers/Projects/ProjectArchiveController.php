<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\ArchiveProjectAction;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectArchiveController extends Controller
{
    public function store(
        Request $request,
        Project $project,
        ArchiveProjectAction $action,
    ): RedirectResponse {
        Gate::authorize('archive', $project);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($project, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Project {$project->code} archived. Historical data is preserved.");
    }
}
