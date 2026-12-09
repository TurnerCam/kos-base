<?php

namespace App\Http\Controllers;

use App\Models\Gatekeeper;
use App\Models\User;
use App\Watchdog\Watchdog;
use App\Watchdog\WatchdogEntry;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Board's view of the watchdog: who looked at other members' information, when and why, and
 * whether the record is intact. Reading it is itself logged, since it shows who was looked up.
 */
class WatchdogController extends Controller
{
    public function index(Request $request): View
    {
        $page = max(1, (int) $request->query('page', 1));
        $withForm = $request->boolean('application_form');
        Watchdog::record($request, 'watchdog.view', 'watchdog', filters: ['page' => $page] + ($withForm ? ['application_form' => true] : []));

        // The membership application form checks each new applicant's email and name against the
        // register. Those checks are recorded, but left out of the list unless asked for.
        $fromForm = fn ($query) => $query->where('action', 'users.lookup')->where('filters', 'like', '%"source":"application-form"%');
        $entries = WatchdogEntry::query()->with('actor')
            ->when(! $withForm, fn ($query) => $query->whereNot($fromForm))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $people = $entries->getCollection()->flatMap(fn ($entry) => array_merge($entry->targetIds(), [$entry->filterValues()['member_id'] ?? null]));
        $names = User::query()->whereIn('id', $people->filter()->unique())->get()->mapWithKeys(fn ($user) => [$user->id => $user->get_name()]);
        $tools = Gatekeeper::query()->pluck('name', 'id');

        return view('watchdog.index', [
            'entries' => $entries,
            'names' => $names,
            'tools' => $tools,
            'reasons' => config('watchdog.reason_categories'),
            'chain' => Watchdog::verify(),
            'withForm' => $withForm,
            'formLookups' => WatchdogEntry::query()->where($fromForm)->count(),
        ]);
    }
}
