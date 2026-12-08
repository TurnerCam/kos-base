<?php

namespace App\Http\Controllers;

use App\Models\Authentication;
use App\Models\Gatekeeper;
use App\Models\User;
use App\Watchdog\Watchdog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(): View
    {
        $reports = [
            [
                'name' => 'Member Status',
                'description' => 'A view of all members in the database and current membership status.',
                'route' => route('reports.member-status-report'),
                'permission' => 'view-user-reports',
            ],
            [
                'name' => 'Member Activity',
                'description' => 'Who used a door or tool, for one member or one tool. Every run is logged in the watchdog.',
                'route' => route('reports.member-activity-report'),
                'permission' => 'watchdog-member-activity-report',
            ],
        ];

        $filtered_reports = [];

        foreach ($reports as $report) {
            // if no additional permissions are required or the user has the permission
            if (! isset($report['permission']) || \Gate::allows($report['permission'])) {
                $filtered_reports[] = $report;
            }
        }

        return view('reports.index', ['reports' => $filtered_reports]);
    }

    public function member_status_report()
    {
        $report_name = 'Member Status';
        $data = User::get();
        $fields = [
            ['name' => 'Name', 'callback' => function ($user) {
                return $user->get_name();
            }],
            ['name' => 'Email', 'callback' => function ($user) {
                return $user->email;
            }],
            ['name' => 'Status', 'callback' => function ($user) {
                return $user->status;
            }],
        ];

        return view('reports.tabular', [
            'report_name' => $report_name,
            'data' => $data,
            'fields' => $fields,
        ]);
    }

    /** Member Activity: the form, with the watchdog's warning. Nothing is shown or logged until it is submitted. */
    public function member_activity_report(): View
    {
        return view('reports.member-activity', $this->memberActivityChoices());
    }

    /**
     * Runs Member Activity: who swiped where, for one member or one tool (or both) over a date range.
     * Watchdog-protected: every run is logged with the reason given, except a member looking up
     * only themselves.
     */
    public function member_activity_run(Request $request): View
    {
        $validated = $this->validateMemberActivity($request);
        $data = $this->memberActivityQuery($validated)->get();
        $this->logMemberActivity($request, 'report.run', $validated, $data->count());

        return view('reports.member-activity', $this->memberActivityChoices() + [
            'data' => $data,
            'run' => $validated,
        ]);
    }

    /** The same report as a CSV file, logged in the watchdog as its own entry. */
    public function member_activity_export(Request $request): StreamedResponse
    {
        $validated = $this->validateMemberActivity($request);
        $data = $this->memberActivityQuery($validated)->get();
        $this->logMemberActivity($request, 'report.export', $validated, $data->count());

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Timestamp', 'Name', 'Gatekeeper']);
            foreach ($data as $authentication) {
                fputcsv($out, [
                    $authentication->lock_in,
                    $authentication->user?->get_name() ?? '',
                    $authentication->gatekeeper?->name ?? '',
                ]);
            }
            fclose($out);
        }, 'member-activity-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function memberActivityChoices(): array
    {
        return [
            'report_name' => 'Member Activity',
            'members' => User::orderBy('first_preferred')->orderBy('last_preferred')->get(),
            'gatekeepers' => Gatekeeper::orderBy('name')->get(),
            'reason_categories' => config('watchdog.reason_categories'),
        ];
    }

    private function validateMemberActivity(Request $request): array
    {
        return $request->validate([
            'fromDate' => 'required|date',
            'toDate' => 'required|date|after_or_equal:fromDate',
            // a member or a tool (or both): the watchdog records exactly what was looked up
            'member_id' => 'nullable|integer|exists:users,id|required_without:gatekeeper_id',
            'gatekeeper_id' => 'nullable|integer|exists:gatekeepers,id',
            'reason_category' => ['required', Rule::in(array_keys(config('watchdog.reason_categories')))],
            'reason' => 'required|string|min:'.config('watchdog.reason_min_length').'|max:1000',
        ], [
            'member_id.required_without' => 'Choose a member or a tool (or both).',
        ]);
    }

    private function memberActivityQuery(array $validated): Builder
    {
        return Authentication::query()->with(['user', 'gatekeeper'])
            ->where('lock_in', '>=', $validated['fromDate'].' 00:00:00')
            ->where('lock_in', '<=', $validated['toDate'].' 23:59:59')
            ->when($validated['member_id'] ?? null, fn ($query, $id) => $query->where('user_id', $id))
            ->when($validated['gatekeeper_id'] ?? null, fn ($query, $id) => $query->where('gatekeeper_id', $id))
            ->orderBy('lock_in', 'desc')
            ->limit(5000); // an arbitrary limit above normal usage to reduce the risk of killing the database
    }

    private function logMemberActivity(Request $request, string $action, array $validated, int $rows): void
    {
        $member = isset($validated['member_id']) ? (int) $validated['member_id'] : null;

        // Looking up only yourself isn't access to someone else's information.
        if ($member !== null && $member === $request->user()->id) {
            return;
        }

        Watchdog::record($request, $action, 'member-activity',
            filters: [
                'fromDate' => $validated['fromDate'],
                'toDate' => $validated['toDate'],
                'member_id' => $member,
                'gatekeeper_id' => isset($validated['gatekeeper_id']) ? (int) $validated['gatekeeper_id'] : null,
            ],
            targets: $member !== null ? [$member] : [],
            rowCount: $rows,
            reason: ['category' => $validated['reason_category'], 'text' => $validated['reason']],
        );
    }
}
