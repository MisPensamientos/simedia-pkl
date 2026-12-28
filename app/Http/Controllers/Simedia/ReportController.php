<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Models\InstagramAccount;
use App\Services\Reports\ReportQueryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportQueryService $reports,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $filters = $this->extractFilters($request);

        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->orderBy('username')
            ->get(['id', 'username', 'status'])
            ->map(fn (InstagramAccount $acc): array => [
                'id' => $acc->id,
                'handle' => $acc->username ? '@'.ltrim($acc->username, '@') : '#'.$acc->id,
                'status' => (string) $acc->status,
            ])
            ->values()
            ->all();

        return Inertia::render('reports', [
            'reports' => $this->reports->allReports($user, $filters, 'en'),
            'accounts' => $accounts,
            'filters' => [
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'account_id' => $filters['account_id'] ? (string) $filters['account_id'] : 'all',
            ],
        ]);
    }

    public function pdf(Request $request, string $type): Response
    {
        abort_unless(in_array($type, ReportQueryService::TYPES, true), 404);

        $user = $request->user();
        $filters = $this->extractFilters($request);
        $locale = $request->query('lang') === 'en' ? 'en' : 'id';
        $report = $this->reports->build($type, $user, $filters, $locale);

        $pdf = Pdf::loadView('reports.pdf', ['report' => $report, 'locale' => $locale])
            ->setPaper('a4', $report['orientation'] ?? 'landscape');

        $prefix = $locale === 'en' ? 'Report' : 'Laporan';
        $filename = sprintf('%s-%s-jhonlinmagz-%s.pdf', $prefix, ucfirst($type), now('Asia/Makassar')->format('Ymd'));

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * @return array{date_from: ?string, date_to: ?string, account_id: ?int, status: ?string}
     */
    private function extractFilters(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'account_id' => ['nullable'],
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $rawAcc = $validated['account_id'] ?? null;
        $accountId = (is_numeric($rawAcc) && (int) $rawAcc > 0) ? (int) $rawAcc : null;

        return [
            'date_from' => ! empty($validated['date_from']) ? (string) $validated['date_from'] : null,
            'date_to' => ! empty($validated['date_to']) ? (string) $validated['date_to'] : null,
            'account_id' => $accountId,
            'status' => ! empty($validated['status']) ? (string) $validated['status'] : null,
        ];
    }
}
