<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport des ventes</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #333; }
        h1 { font-size: 20px; color: #1a56db; margin-bottom: 5px; }
        .subtitle { font-size: 12px; color: #666; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { background: #1a56db; color: white; padding: 6px 8px; text-align: left; font-size: 10px; }
        td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; font-size: 10px; }
        .text-right { text-align: right; }
        .summary { background: #f9fafb; padding: 10px; border-radius: 4px; margin-bottom: 15px; }
        .summary strong { color: #1a56db; }
        .footer { margin-top: 20px; text-align: center; font-size: 9px; color: #999; }
    </style>
</head>
<body>
    <h1>Rapport des ventes</h1>
    <p class="subtitle">
        @if($data['date_from'] && $data['date_to'])
            Du {{ $data['date_from'] }} au {{ $data['date_to'] }}
        @elseif($data['date_from'])
            À partir du {{ $data['date_from'] }}
        @elseif($data['date_to'])
            Jusqu'au {{ $data['date_to'] }}
        @else
            Toutes les périodes
        @endif
    </p>

    <div class="summary">
        <strong>Total ventes :</strong> {{ $data['count'] }} |
        <strong>Chiffre d'affaires :</strong> {{ number_format($data['total'], 2, ',', ' ') }}
    </div>

    <table>
        <thead>
            <tr>
                <th>N° Ticket</th>
                <th>Date</th>
                <th>Caissier</th>
                <th>Paiement</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['sales'] as $sale)
            <tr>
                <td>{{ $sale->sale_number }}</td>
                <td>{{ $sale->sale_date->format('d/m/Y H:i') }}</td>
                <td>{{ $sale->user->name }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $sale->payment_method)) }}</td>
                <td class="text-right">{{ number_format($sale->total, 2, ',', ' ') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        Rapport généré le {{ now()->format('d/m/Y à H:i') }}
    </div>
</body>
</html>
