<?php

namespace App\Http\Controllers;

use App\Http\Requests\EntryRequest;
use App\Ledger;
use App\Models\Security;
use App\Models\Trade;
use App\Models\User;
use BcMath\Number;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortfolioController extends Controller
{
    public function __construct(private Ledger $ledger) {}

    public function login(Request $request): RedirectResponse
    {
        if (! Auth::attempt($request->validate(['email' => 'required|email', 'password' => 'required|string']))) {
            return back()->withErrors(['email' => 'Check your email and password.']);
        }
        $request->session()->regenerate();

        return redirect('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function securities(): Builder
    {
        return Security::whereUserId(auth()->id());
    }

    public function security(EntryRequest $request): RedirectResponse
    {
        $security = $this->securities()->create($request->validated() + ['user_id' => auth()->id()]);

        return back()->with('selected', $security->id)->with('message', 'Security added');
    }

    public function manage(int $id, string $action): RedirectResponse
    {
        $security = $this->securities()->findOrFail($id);
        if ($action == 'delete') {
            if ($security->trades()->exists() || DB::table('quotes')->whereSecurityId($id)->exists()) {
                return back()->withErrors(['symbol' => 'Archive securities with history.']);
            }
            $security->delete();
        } else {
            $security->update(['archived' => $action == 'archive']);
        }

        return back();
    }

    public function quote(EntryRequest $request): RedirectResponse
    {
        DB::table('quotes')->insert($request->validated());

        return back()->with('message', 'Price recorded');
    }

    public function preferences(EntryRequest $request): RedirectResponse
    {
        $request->user()->forceFill($request->validated())->save();

        return back()->with('message', 'Preferences saved');
    }

    public function save(EntryRequest $request, ?Trade $trade = null): RedirectResponse
    {
        $this->write($trade, $request->validated());

        return redirect('/trades')->with('message', 'Execution saved');
    }

    public function void(Trade $trade): RedirectResponse
    {
        $this->write($trade, null);

        return redirect('/trades')->with('message', 'Execution voided');
    }

    private function write(?Trade $trade, ?array $data): void
    {
        DB::transaction(function () use ($trade, $data) {
            $user = User::lockForUpdate()->findOrFail(auth()->id());
            if ($trade) {
                $trade->refresh();
                Gate::authorize('update', $trade);
                $previous = $trade->toArray();
            } else {
                if (Trade::whereUserId($user->id)->whereToken($data['token'])->exists()) {
                    return;
                }
                $trade = new Trade(['user_id' => $user->id, 'token' => $data['token']]);
                $previous = null;
            }
            if ($data === null) {
                $trade->voided_at = now();
            } else {
                $security = $this->securities()->lockForUpdate()->findOrFail($data['security_id']);
                if ($security->archived && $security->id != $trade->security_id && $data['side'] == 'BUY') {
                    throw ValidationException::withMessages(['security_id' => 'Restore before buying.']);
                }
                unset($data['token']);
                $amounts = $this->ledger->amounts($data);
                unset($data['other'],$data['label']);
                $trade->fill(array_merge($data, $amounts));
            }
            $trade->save();
            $this->ledger->replay($user->id, $user->rate);
            DB::table('audits')->insert(['trade_id' => $trade->id, 'user_id' => $user->id, 'previous' => $previous ? json_encode($previous) : null, 'current' => json_encode($trade->toArray()), 'created_at' => now()]);
        });
    }

    public function detail(Trade $trade, ?string $edit = null): View
    {
        Gate::authorize('update', $trade);

        return view('portfolio', ['page' => $edit ?? 'detail', 'trade' => $trade, 'securities' => $this->securities()->get()]);
    }

    public function index(Request $request, string $page = 'dashboard'): View|StreamedResponse
    {
        $user = $request->user();
        $securities = $this->securities()->orderBy('symbol')->get();
        $quotes = DB::table('quotes')->join('securities', 'security_id', '=', 'securities.id')->where('user_id', $user->id)->select('symbol', 'quotes.*')->orderByDesc('observed_at')->orderByDesc('quotes.id')->get();
        $report = $this->ledger->replay($user->id, $user->rate);
        $positions = collect($report['positions'])->filter(fn (array $p) => ($p['quantity'] == 0) == ($page == 'closed'));
        $filters = $request->validate(['side' => 'nullable|in:BUY,SELL', 'security_id' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'sort' => 'nullable|in:asc,desc']);
        $rows = $report['trades']->filter(function (Trade $trade) use ($filters) {
            return (empty($filters['side']) || $trade->side == $filters['side']) && (empty($filters['security_id']) || $trade->security_id == $filters['security_id']) && (empty($filters['from']) || $trade->day >= $filters['from']) && (empty($filters['to']) || $trade->day <= $filters['to']);
        });
        if (($filters['sort'] ?? 'desc') == 'desc') {
            $rows = $rows->reverse();
        }
        $summary = [];
        foreach (['BUY', 'SELL'] as $side) {
            foreach (['gross', 'fees', 'net'] as $key) {
                $summary[$side][$key] = $rows->where('side', $side)->reduce(fn (string $sum, Trade $row) => bcadd($sum, $row->$key, 2), '0.00');
            }
        }
        $records = $rows->map(fn (Trade $t) => ['id' => $t->id, 'day' => $t->day, 'sequence' => $t->sequence, 'execution' => $t->execution, 'symbol' => $t->security->symbol] + $t->only(['side', 'quantity', 'price', 'gross', 'fees', 'net', 'status', 'reference', 'settlement', 'notes']))->values();
        if ($request->has('csv') && in_array($page, ['trades', 'holdings', 'closed'])) {
            return $this->export($page, $page == 'trades' ? $records : $positions, $summary, $report['totals']);
        }
        $rows = new LengthAwarePaginator($records->forPage($request->integer('page', 1), 20), $records->count(), 20, null, ['path' => $request->url(), 'query' => $request->query()]);

        return view('portfolio', compact('page', 'securities', 'quotes', 'positions', 'rows', 'summary') + $report);
    }

    private function export(string $page, iterable $rows, array $summary, array $totals): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows, $page, $summary, $totals) {
            $out = fopen('php://output', 'w');
            $write = function (array $row) use ($out): void {
                fputcsv($out, array_map(function (mixed $value): string {
                    if ($value instanceof Number) {
                        return (string) Ledger::round($value);
                    }

                    return preg_match('/^[\s]*[=+@-]/u', (string) $value) ? "'".$value : (string) $value;
                }, $row), ',', '"', '');
            };
            $columns = $page == 'trades' ? ['id', 'day', 'sequence', 'execution', 'symbol', 'side', 'quantity', 'price', 'gross', 'fees', 'net', 'status', 'reference', 'settlement', 'notes'] : ['symbol', 'quantity', 'cost', 'average', 'price', 'observed', 'type', 'market', 'estimated', 'liquidation', 'before', 'after', 'return', 'realized'];
            $write($columns);
            foreach ($rows as $row) {

                if (isset($row['average'])) {
                    $row['average'] = (string) Ledger::round($row['average'], 6);
                }
                $write(array_replace(array_fill_keys($columns, null), array_intersect_key($row, array_flip($columns))));
            }
            if ($page == 'trades') {
                foreach ($summary as $side => $values) {
                    $write(['', '', '', '', 'Total', $side, '', '', ...array_values($values), '', '', '', '']);
                }
            } else {
                $total = ['symbol' => 'Total', 'realized' => new Number(0)];
                foreach ($rows as $row) {
                    $total['realized'] = $total['realized']->add($row['realized']);
                }
                if ($page == 'holdings') {
                    $total += array_intersect_key($totals, array_flip($columns));
                    if (! collect($rows)->contains(fn (array $item) => isset($item['market']))) {
                        foreach (['market', 'estimated', 'liquidation', 'before', 'after'] as $field) {
                            $total[$field] = null;
                        }
                    }
                }
                $write(array_replace(array_fill_keys($columns, null), $total));
            }
            fclose($out);
        }, $page.'.csv');
    }
}
