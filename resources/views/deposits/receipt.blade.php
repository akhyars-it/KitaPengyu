<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Deposit Receipt</title>
</head>
<body>
    <h1>Deposit Receipt</h1>
    <p>House Name: {{ $houseName }}</p>
    <p>Tenant Name: {{ $tenantName }}</p>
    <p>Deposit Name: {{ $depositName }}</p>
    <p>Original Amount: {{ $originalAmount }}</p>

    <h2>Deductions</h2>
    @if ($deductions->isEmpty())
        <p>No deductions.</p>
    @else
        <ul>
            @foreach ($deductions as $deduction)
                <li>{{ $deduction->description }} — {{ \App\Support\Money::format($deduction->amount_sen) }}</li>
            @endforeach
        </ul>
    @endif

    <p>Final Refunded Amount: {{ $finalRefundedAmount }}</p>
</body>
</html>
