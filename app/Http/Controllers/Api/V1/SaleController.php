<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\StoreSaleReturnRequest;
use App\Http\Resources\SaleResource;
use App\Http\Resources\SaleReturnResource;
use App\Models\Sale;
use App\Services\SaleService;
use App\Traits\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    use ApiResponse;

    public function __construct(
        private SaleService $saleService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Sale::with(['user', 'items']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('sale_number', 'like', "%{$search}%")
                  ->orWhere('invoice_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('sale_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('sale_date', '<=', $request->date_to);
        }

        $query->orderByDesc('sale_date');

        $sales = $query->paginate($request->input('per_page', 15));

        return $this->success(SaleResource::collection($sales)->response()->getData(true));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        $sale = $this->saleService->createSale($request->validated());

        $sale->load(['items', 'payments', 'user']);

        return $this->created(new SaleResource($sale));
    }

    public function show(Sale $sale): JsonResponse
    {
        $sale->load(['items', 'payments', 'returns.items.saleItem', 'user']);

        return $this->success(new SaleResource($sale));
    }

    public function ticket(Sale $sale): JsonResponse
    {
        $ticketData = $this->saleService->generateTicketData($sale);

        return $this->success($ticketData);
    }

    public function invoice(Sale $sale)
    {
        $sale->load(['items', 'payments', 'user', 'company']);

        if (!$sale->invoice_number) {
            $sale->update([
                'invoice_number' => $this->saleService->generateInvoiceNumber($sale->company_id),
            ]);
            $sale->refresh();
        }

        $pdf = Pdf::loadView('invoices.sale', ['sale' => $sale]);

        return $pdf->download("facture-{$sale->invoice_number}.pdf");
    }

    public function processReturn(Sale $sale, StoreSaleReturnRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $saleReturn = $this->saleService->processReturn(
            sale: $sale,
            returnItems: $validated['items'],
            reason: $validated['reason'],
        );

        $saleReturn->load(['items.saleItem', 'user']);

        return $this->created(new SaleReturnResource($saleReturn));
    }
}
