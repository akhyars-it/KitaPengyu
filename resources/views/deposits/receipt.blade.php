<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Deposit Settlement Receipt — Rumah</title>
    <style>
        @page {
            margin: 28px 32px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            color: #1C1917;
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 12px;
            line-height: 1.45;
            background: #FFFFFF;
        }

        .accent-bar {
            height: 6px;
            background: #14532D;
            margin: 0 0 22px 0;
        }

        .header-table,
        .meta-table,
        .deductions-table,
        .footer-table,
        .total-table {
            width: 100%;
            border-collapse: collapse;
        }

        .brand-cell {
            vertical-align: middle;
            width: 48%;
        }

        .brand-badge {
            display: inline-block;
            width: 28px;
            height: 28px;
            line-height: 28px;
            text-align: center;
            background: #14532D;
            color: #FFFFFF;
            font-size: 14px;
            font-weight: bold;
            border-radius: 6px;
            vertical-align: middle;
        }

        .brand-wordmark {
            display: inline-block;
            margin-left: 8px;
            font-size: 20px;
            font-weight: bold;
            color: #1C1917;
            letter-spacing: -0.02em;
            vertical-align: middle;
        }

        .doc-meta {
            text-align: right;
            vertical-align: middle;
            width: 52%;
        }

        .doc-title {
            margin: 0;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #14532D;
        }

        .doc-date {
            margin: 4px 0 0 0;
            font-size: 11px;
            color: #57534E;
        }

        .section-label {
            margin: 22px 0 8px 0;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #57534E;
        }

        .meta-box {
            background: #FAF9F6;
            border: 1px solid #E7E5E4;
            border-radius: 8px;
            padding: 4px 0;
        }

        .meta-table td {
            padding: 8px 14px;
            vertical-align: top;
            border-bottom: 1px solid #E7E5E4;
        }

        .meta-table tr:last-child td {
            border-bottom: none;
        }

        .meta-label {
            width: 38%;
            color: #57534E;
            font-size: 11px;
        }

        .meta-value {
            width: 62%;
            color: #1C1917;
            font-weight: bold;
            font-size: 12px;
        }

        .meta-value.amount {
            text-align: right;
            font-family: DejaVu Sans Mono, Courier, monospace;
            font-variant-numeric: tabular-nums;
        }

        .deductions-table th,
        .deductions-table td {
            padding: 9px 12px;
            border: 1px solid #E7E5E4;
            vertical-align: top;
        }

        .deductions-table th {
            background: #FAF9F6;
            color: #57534E;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            text-align: left;
        }

        .deductions-table th.amount,
        .deductions-table td.amount {
            text-align: right;
            width: 28%;
            font-family: DejaVu Sans Mono, Courier, monospace;
            font-variant-numeric: tabular-nums;
        }

        .deductions-table td.empty {
            color: #78716C;
            font-style: italic;
            text-align: center;
        }

        .total-box {
            margin-top: 22px;
            background: #ECFDF5;
            border: 1px solid #A7F3D0;
            border-radius: 8px;
            padding: 2px 0;
        }

        .total-table td {
            padding: 14px 16px;
            vertical-align: middle;
        }

        .total-label {
            color: #14532D;
            font-size: 12px;
            font-weight: bold;
        }

        .total-amount {
            text-align: right;
            color: #14532D;
            font-size: 18px;
            font-weight: bold;
            font-family: DejaVu Sans Mono, Courier, monospace;
            font-variant-numeric: tabular-nums;
        }

        .footer {
            margin-top: 28px;
            padding-top: 12px;
            border-top: 1px solid #E7E5E4;
            color: #78716C;
            font-size: 10px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="accent-bar"></div>

    <table class="header-table">
        <tr>
            <td class="brand-cell">
                <span class="brand-badge">R</span>
                <span class="brand-wordmark">Rumah</span>
            </td>
            <td class="doc-meta">
                <p class="doc-title">Deposit Settlement Receipt</p>
                <p class="doc-date">Generated {{ now('Asia/Kuala_Lumpur')->format('d M Y, g:i A') }}</p>
            </td>
        </tr>
    </table>

    <p class="section-label">Settlement details</p>
    <div class="meta-box">
        <table class="meta-table">
            <tr>
                <td class="meta-label">House</td>
                <td class="meta-value">{{ $houseName }}</td>
            </tr>
            <tr>
                <td class="meta-label">Tenant</td>
                <td class="meta-value">{{ $tenantName }}</td>
            </tr>
            <tr>
                <td class="meta-label">Deposit Type</td>
                <td class="meta-value">{{ $depositName }}</td>
            </tr>
            <tr>
                <td class="meta-label">Status</td>
                <td class="meta-value">{{ $statusLabel }}</td>
            </tr>
            <tr>
                <td class="meta-label">Closed On</td>
                <td class="meta-value">{{ $closedAt }}</td>
            </tr>
            <tr>
                <td class="meta-label">Original Deposit</td>
                <td class="meta-value amount">{{ $originalAmount }}</td>
            </tr>
        </table>
    </div>

    <p class="section-label">Deductions</p>
    <table class="deductions-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="amount">Amount</th>
            </tr>
        </thead>
        <tbody>
            @if ($deductions->isEmpty())
                <tr>
                    <td colspan="2" class="empty">No deductions applied.</td>
                </tr>
            @else
                @foreach ($deductions as $deduction)
                    <tr>
                        <td>{{ $deduction->description }}</td>
                        <td class="amount">{{ \App\Support\Money::format($deduction->amount_sen) }}</td>
                    </tr>
                @endforeach
            @endif
        </tbody>
    </table>

    <div class="total-box">
        <table class="total-table">
            <tr>
                <td class="total-label">{{ $finalAmountLabel }}</td>
                <td class="total-amount">{{ $finalAmount }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        Generated by Rumah • Shared Rental House Ledger
    </div>
</body>
</html>
