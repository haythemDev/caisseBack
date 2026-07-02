<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Traits\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    use ApiResponse;

    public function sales(Request $request): JsonResponse
    {
        $query = Sale::with(['user'])
            ->where('status', '!=', 'returned');

        if ($request->filled('date_from')) {
            $query->whereDate('sale_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('sale_date', '<=', $request->date_to);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $totalSales = (clone $query)->count();
        $totalRevenue = (clone $query)->sum('total');
        $totalDiscount = (clone $query)->sum('discount_amount');

        $byPaymentMethod = (clone $query)
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as total'))
            ->groupBy('payment_method')
            ->get();

        $byCashier = (clone $query)
            ->select('user_id', DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as total'))
            ->groupBy('user_id')
            ->with('user:id,name')
            ->get()
            ->map(fn($row) => [
                'user' => $row->user->name,
                'count' => $row->count,
                'total' => $row->total,
            ]);

        $topProducts = SaleItem::select(
                'product_name',
                DB::raw('SUM(quantity) as total_qty'),
                DB::raw('SUM(total) as total_amount'),
            )
            ->whereHas('sale', function ($q) use ($request) {
                $q->where('status', '!=', 'returned');
                if ($request->filled('date_from')) $q->whereDate('sale_date', '>=', $request->date_from);
                if ($request->filled('date_to')) $q->whereDate('sale_date', '<=', $request->date_to);
            })
            ->groupBy('product_name')
            ->orderByDesc('total_amount')
            ->limit(20)
            ->get();

        $dailySales = (clone $query)
            ->select(DB::raw('DATE(sale_date) as date'), DB::raw('COUNT(*) as count'), DB::raw('SUM(total) as total'))
            ->groupBy(DB::raw('DATE(sale_date)'))
            ->orderBy('date')
            ->get();

        return $this->success([
            'total_sales' => $totalSales,
            'total_revenue' => round($totalRevenue, 2),
            'total_discount' => round($totalDiscount, 2),
            'by_payment_method' => $byPaymentMethod,
            'by_cashier' => $byCashier,
            'top_products' => $topProducts,
            'daily_sales' => $dailySales,
        ]);
    }

    public function stock(): JsonResponse
    {
        $products = Product::with(['category'])
            ->where('is_active', true)
            ->get();

        $totalProducts = $products->count();
        $totalValue = $products->sum(fn($p) => $p->stock_quantity * $p->buy_price);
        $sellValue = $products->sum(fn($p) => $p->stock_quantity * $p->sell_price);
        $outOfStock = $products->where('stock_quantity', '<=', 0)->count();
        $lowStock = $products->filter(fn($p) => $p->stock_quantity > 0 && $p->stock_quantity <= $p->stock_alert_threshold)->count();

        $byCategory = $products->groupBy(fn($p) => $p->category?->name ?? 'Sans catégorie')
            ->map(fn($items, $cat) => [
                'category' => $cat,
                'count' => $items->count(),
                'total_qty' => $items->sum('stock_quantity'),
                'value' => round($items->sum(fn($p) => $p->stock_quantity * $p->buy_price), 2),
            ])
            ->values();

        return $this->success([
            'total_products' => $totalProducts,
            'total_buy_value' => round($totalValue, 2),
            'total_sell_value' => round($sellValue, 2),
            'out_of_stock' => $outOfStock,
            'low_stock' => $lowStock,
            'by_category' => $byCategory,
        ]);
    }

    public function expenses(Request $request): JsonResponse
    {
        $query = Expense::with(['category']);

        if ($request->filled('date_from')) {
            $query->whereDate('expense_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('expense_date', '<=', $request->date_to);
        }

        $totalExpenses = (clone $query)->sum('amount');

        $byCategory = (clone $query)
            ->select('expense_category_id', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
            ->groupBy('expense_category_id')
            ->with('category:id,name')
            ->get()
            ->map(fn($row) => [
                'category' => $row->category?->name ?? 'Sans catégorie',
                'total' => round($row->total, 2),
                'count' => $row->count,
            ]);

        $monthly = (clone $query)
            ->select(
                DB::raw('YEAR(expense_date) as year'),
                DB::raw('MONTH(expense_date) as month'),
                DB::raw('SUM(amount) as total'),
            )
            ->groupBy(DB::raw('YEAR(expense_date)'), DB::raw('MONTH(expense_date)'))
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        return $this->success([
            'total_expenses' => round($totalExpenses, 2),
            'by_category' => $byCategory,
            'monthly' => $monthly,
        ]);
    }

    public function profit(Request $request): JsonResponse
    {
        $salesQuery = Sale::where('status', '!=', 'returned');
        $expensesQuery = Expense::query();

        if ($request->filled('date_from')) {
            $salesQuery->whereDate('sale_date', '>=', $request->date_from);
            $expensesQuery->whereDate('expense_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $salesQuery->whereDate('sale_date', '<=', $request->date_to);
            $expensesQuery->whereDate('expense_date', '<=', $request->date_to);
        }

        $totalRevenue = $salesQuery->sum('total');
        $totalExpenses = $expensesQuery->sum('amount');

        $costOfGoods = SaleItem::whereHas('sale', function ($q) use ($request) {
            $q->where('status', '!=', 'returned');
            if ($request->filled('date_from')) $q->whereDate('sale_date', '>=', $request->date_from);
            if ($request->filled('date_to')) $q->whereDate('sale_date', '<=', $request->date_to);
        })->get()->sum(function ($item) {
            $product = Product::find($item->product_id);
            return $product ? $item->quantity * $product->buy_price : 0;
        });

        $grossProfit = $totalRevenue - $costOfGoods;
        $netProfit = $grossProfit - $totalExpenses;

        return $this->success([
            'total_revenue' => round($totalRevenue, 2),
            'cost_of_goods' => round($costOfGoods, 2),
            'gross_profit' => round($grossProfit, 2),
            'total_expenses' => round($totalExpenses, 2),
            'net_profit' => round($netProfit, 2),
            'gross_margin' => $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 2) : 0,
            'net_margin' => $totalRevenue > 0 ? round(($netProfit / $totalRevenue) * 100, 2) : 0,
        ]);
    }

    public function exportSalesPdf(Request $request)
    {
        $salesData = $this->getSalesReportData($request);

        $pdf = Pdf::loadView('reports.sales', ['data' => $salesData]);

        return $pdf->download('rapport-ventes.pdf');
    }

    private function getSalesReportData(Request $request): array
    {
        $query = Sale::with(['user'])->where('status', '!=', 'returned');
        if ($request->filled('date_from')) $query->whereDate('sale_date', '>=', $request->date_from);
        if ($request->filled('date_to')) $query->whereDate('sale_date', '<=', $request->date_to);

        return [
            'sales' => $query->orderByDesc('sale_date')->limit(500)->get(),
            'total' => $query->sum('total'),
            'count' => $query->count(),
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
        ];
    }
}
