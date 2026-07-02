<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Facture {{ $sale->invoice_number }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #333; }
        .header { display: flex; justify-content: space-between; margin-bottom: 30px; }
        .company-info { font-size: 11px; line-height: 1.6; }
        .company-name { font-size: 18px; font-weight: bold; color: #1a56db; }
        .invoice-title { text-align: right; }
        .invoice-title h1 { font-size: 28px; color: #1a56db; margin-bottom: 5px; }
        .invoice-title p { font-size: 11px; color: #666; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 20px; padding: 10px; background: #f9fafb; border-radius: 4px; }
        .info-block p { line-height: 1.6; font-size: 11px; }
        .info-block strong { color: #111; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { background: #1a56db; color: white; padding: 8px 10px; text-align: left; font-size: 11px; }
        td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; font-size: 11px; }
        tr:nth-child(even) td { background: #f9fafb; }
        .text-right { text-align: right; }
        .totals { width: 300px; margin-left: auto; }
        .totals td { padding: 6px 10px; }
        .totals .total-row td { font-weight: bold; font-size: 14px; border-top: 2px solid #1a56db; color: #1a56db; }
        .footer { margin-top: 40px; text-align: center; font-size: 10px; color: #999; border-top: 1px solid #e5e7eb; padding-top: 10px; }
    </style>
</head>
<body>
    <table style="width:100%; margin-bottom:30px; border:none;">
        <tr>
            <td style="border:none; vertical-align:top; width:60%; padding:0;">
                <div class="company-name">{{ $sale->company->name }}</div>
                <div class="company-info">
                    @if($sale->company->address)<p>{{ $sale->company->address }}</p>@endif
                    @if($sale->company->phone)<p>Tél: {{ $sale->company->phone }}</p>@endif
                    @if($sale->company->email)<p>{{ $sale->company->email }}</p>@endif
                </div>
            </td>
            <td style="border:none; vertical-align:top; text-align:right; padding:0;">
                <h1 style="font-size:28px; color:#1a56db; margin-bottom:5px;">FACTURE</h1>
                <p style="font-size:11px; color:#666;">N° {{ $sale->invoice_number }}</p>
                <p style="font-size:11px; color:#666;">Ticket: {{ $sale->sale_number }}</p>
            </td>
        </tr>
    </table>

    <table style="width:100%; margin-bottom:20px; border:none; background:#f9fafb;">
        <tr>
            <td style="border:none; padding:10px; width:50%;">
                <strong>Date:</strong> {{ $sale->sale_date->format('d/m/Y H:i') }}<br>
                <strong>Caissier:</strong> {{ $sale->user->name }}<br>
                <strong>Paiement:</strong> {{ ucfirst(str_replace('_', ' ', $sale->payment_method)) }}
            </td>
            <td style="border:none; padding:10px; width:50%; text-align:right;">
                <strong>Statut:</strong> {{ $sale->status === 'completed' ? 'Complétée' : ($sale->status === 'returned' ? 'Retournée' : 'Partiellement retournée') }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>Produit</th>
                <th class="text-right">Qté</th>
                <th class="text-right">Prix unit.</th>
                <th class="text-right">Remise</th>
                <th class="text-right">TVA</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sale->items as $item)
            <tr>
                <td>{{ $item->product_name }}</td>
                <td class="text-right">{{ $item->quantity }}</td>
                <td class="text-right">{{ number_format($item->unit_price, 2, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->discount_amount, 2, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->tax_amount, 2, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->total, 2, ',', ' ') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Sous-total</td>
            <td class="text-right">{{ number_format($sale->subtotal, 2, ',', ' ') }}</td>
        </tr>
        @if($sale->discount_amount > 0)
        <tr>
            <td>Remise</td>
            <td class="text-right">-{{ number_format($sale->discount_amount, 2, ',', ' ') }}</td>
        </tr>
        @endif
        @if($sale->tax_amount > 0)
        <tr>
            <td>TVA</td>
            <td class="text-right">{{ number_format($sale->tax_amount, 2, ',', ' ') }}</td>
        </tr>
        @endif
        <tr class="total-row">
            <td>TOTAL</td>
            <td class="text-right">{{ number_format($sale->total, 2, ',', ' ') }}</td>
        </tr>
        <tr>
            <td>Payé</td>
            <td class="text-right">{{ number_format($sale->amount_paid, 2, ',', ' ') }}</td>
        </tr>
        @if($sale->change_amount > 0)
        <tr>
            <td>Monnaie</td>
            <td class="text-right">{{ number_format($sale->change_amount, 2, ',', ' ') }}</td>
        </tr>
        @endif
    </table>

    @if($sale->notes)
    <div style="margin-top:20px; padding:10px; background:#f9fafb; border-radius:4px;">
        <strong>Notes:</strong> {{ $sale->notes }}
    </div>
    @endif

    <div class="footer">
        <p>{{ $sale->company->name }} — Merci pour votre achat</p>
    </div>
</body>
</html>
