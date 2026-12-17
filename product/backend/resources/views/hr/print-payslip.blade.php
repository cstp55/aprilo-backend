<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip {{ $payslip->payslip_number }} — {{ $branding['display_name'] }}</title>
    <style>
        body { font-family: 'Inter', Arial, sans-serif; color: #0f172a; margin: 28px; background: #fff; }
        .slip { max-width: 780px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 24px 28px; }
        .head { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 14px; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 16px 0; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 13px; }
        th, td { border: 1px solid #e2e8f0; padding: 9px 12px; text-align: left; }
        th { background: #f8fafc; }
        .net { margin-top: 18px; padding: 14px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; display: flex; justify-content: space-between; font-size: 16px; font-weight: 700; }
        @media print { .no-print { display: none; } body { margin: 0; } .slip { border: 0; } }
    </style>
</head>
<body>
    <div class="slip">
        <div class="head">
            <div>
                <h2 style="margin: 0;">{{ $branding['display_name'] }}</h2>
                <div style="font-size: 12px; color: #475569;">Salary Slip for {{ sprintf('%02d/%04d', $payslip->pay_month, $payslip->pay_year) }}</div>
            </div>
            <div style="text-align: right; font-size: 12.5px;">
                <strong>{{ $payslip->payslip_number }}</strong><br>
                Tax Regime: {{ strtoupper($payslip->tax_regime) }}
            </div>
        </div>
        <div class="meta">
            <div><strong>Employee:</strong> {{ $payslip->employee?->name }}</div>
            <div><strong>Email:</strong> {{ $payslip->employee?->email }}</div>
            <div><strong>Paid Days:</strong> {{ $payslip->paid_days }} / {{ $payslip->working_days }}</div>
            <div><strong>Status:</strong> {{ strtoupper($payslip->status) }}</div>
        </div>
        <table>
            <thead>
                <tr><th>Earnings</th><th>Amount (₹)</th><th>Deductions</th><th>Amount (₹)</th></tr>
            </thead>
            <tbody>
                <tr><td>Basic Salary</td><td>{{ number_format($payslip->basic_salary) }}</td><td>Provident Fund (PF)</td><td>{{ number_format($payslip->pf_deduction) }}</td></tr>
                <tr><td>House Rent Allowance (HRA)</td><td>{{ number_format($payslip->hra) }}</td><td>Professional Tax (PT)</td><td>{{ number_format($payslip->professional_tax) }}</td></tr>
                <tr><td>Special Allowance</td><td>{{ number_format($payslip->special_allowance) }}</td><td>Income Tax (TDS)</td><td>{{ number_format($payslip->tds_tax) }}</td></tr>
                <tr><td>Bonus / Reimbursements</td><td>{{ number_format($payslip->bonus_or_reimbursements) }}</td><td>Other Deductions</td><td>{{ number_format($payslip->other_deductions) }}</td></tr>
                <tr><th>Gross Earnings</th><th>₹{{ number_format($payslip->gross_pay) }}</th><th>Total Deductions</th><th>₹{{ number_format($payslip->total_deductions) }}</th></tr>
            </tbody>
        </table>
        <div class="net">
            <span>Net Pay Credited</span>
            <span style="color: #047857;">₹{{ number_format($payslip->net_pay) }}</span>
        </div>
        <div class="no-print" style="margin-top: 18px; text-align: right;">
            <button onclick="window.print()" style="padding: 8px 16px; background: #059669; color: #fff; border: 0; border-radius: 8px; cursor: pointer; font-weight: 600;">Print / Save as PDF</button>
        </div>
    </div>
</body>
</html>
