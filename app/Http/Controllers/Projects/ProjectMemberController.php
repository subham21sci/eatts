<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\AddProjectMemberAction;
use App\Actions\Projects\RemoveProjectMemberAction;
use App\Enums\ProjectMemberRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\AddProjectMemberRequest;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectMemberController extends Controller
{
    public function store(
        AddProjectMemberRequest $request,
        Project $project,
        AddProjectMemberAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $employee = Employee::findOrFail($request->integer('employee_id'));
        $role = ProjectMemberRole::from($request->string('project_role')->toString());

        try {
            $action->handle($project, $employee, $role, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "{$employee->employee_code} added to {$project->code}.");
    }

    public function destroy(
        Request $request,
        Project $project,
        ProjectMember $member,
        RemoveProjectMemberAction $action,
    ): RedirectResponse {
        Gate::authorize('manageMembers', $project);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($project, $member, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('projects.show', $project)
            ->with('success', 'Member removed from project. Membership history is preserved.');
    }
}
