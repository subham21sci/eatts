<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employees;

use App\Actions\Employees\DeactivateEmployeeAction;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeDeactivationController extends Controller
{
    public function store(
        Request $request,
        Employee $employee,
        DeactivateEmployeeAction $action,
    ): RedirectResponse {
        Gate::authorize('deactivate', $employee);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($employee, $actor, $validated['reason'] ?? null);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Employee {$employee->employee_code} has been deactivated. Historical records are preserved.");
    }
}
