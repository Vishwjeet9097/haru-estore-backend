@extends('emails.layout')

@section('content')
  <div style="text-align:center;margin-bottom:22px;">
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#FDF2F0;border:1px solid #EDC9C1;color:#A9543F;font-size:12px;font-weight:700;margin-bottom:14px;">
      {{ !empty($forAdmin) ? 'Admin Alert · Payment Failed' : 'Payment Incomplete' }}
    </div>
    <h1 style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:25px;font-weight:700;color:#3D3028;line-height:1.25;">
      @if(!empty($forAdmin))
        Payment failed for {{ $order->order_number }}
      @else
        We couldn’t complete your payment
      @endif
    </h1>
    <p style="margin:10px auto 0;max-width:460px;font-size:14px;line-height:1.6;color:#6F625A;">
      @if(!empty($forAdmin))
        Customer <strong>{{ $order->customer_name }}</strong> ({{ $order->customer_email }}) had a failed/cancelled payment attempt on Vishu eStore.
      @else
        No worries, {{ $order->customer_name }}! Your order has not been charged (if any amount was deducted, Razorpay typically refunds it automatically within 5–7 business days).
      @endif
    </p>
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border:1px solid #E8DDD4;border-radius:18px;margin-bottom:22px;">
    <tr>
      <td style="padding:14px 18px;font-size:13px;color:#6F625A;">Order Number</td>
      <td align="right" style="padding:14px 18px;font-size:13px;font-weight:700;color:#3D3028;">{{ $order->order_number }}</td>
    </tr>
    <tr>
      <td style="padding:10px 18px;border-top:1px solid #EFE4DC;font-size:13px;color:#6F625A;">Amount</td>
      <td align="right" style="padding:10px 18px;border-top:1px solid #EFE4DC;font-size:14px;font-weight:700;color:#A9543F;">₹{{ number_format((int) $order->total) }}</td>
    </tr>
    <tr>
      <td style="padding:10px 18px 14px;border-top:1px solid #EFE4DC;font-size:13px;color:#6F625A;">Reason</td>
      <td align="right" style="padding:10px 18px 14px;border-top:1px solid #EFE4DC;font-size:13px;color:#3D3028;">{{ $reason }}</td>
    </tr>
  </table>

  <div style="text-align:center;">
    <a href="{{ $ctaUrl }}" style="display:inline-block;padding:13px 30px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;">
      {{ !empty($forAdmin) ? 'Review in Admin' : 'Return to Checkout' }}
    </a>
  </div>
@endsection
