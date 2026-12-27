@extends('emails.layout')

@section('content')
  <div style="text-align:center;margin-bottom:22px;">
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#EEF3EC;border:1px solid #D1DEC9;color:#5F5C3F;font-size:12px;font-weight:700;margin-bottom:14px;">
      {{ !empty($forAdmin) ? 'Admin Order Alert · Paid' : 'Payment Confirmed · Thank You' }}
    </div>
    <h1 style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:26px;font-weight:700;color:#3D3028;line-height:1.25;">
      @if(!empty($forAdmin))
        New paid order received!
      @else
        Your Vishu eStore downloads are ready, {{ $order->customer_name }}!
      @endif
    </h1>
    <p style="margin:10px auto 0;max-width:460px;font-size:14px;line-height:1.6;color:#6F625A;">
      @if(!empty($forAdmin))
        Customer <strong>{{ $order->customer_name }}</strong> ({{ $order->customer_email }}) just completed a payment on Vishu eStore.
      @else
        Thank you for supporting Vishu eStore. Your payment has been verified and your private PDF download links are unlocked in your account.
      @endif
    </p>
  </div>

  <!-- Order Meta Card -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border:1px solid #E8DDD4;border-radius:18px;margin-bottom:20px;">
    <tr>
      <td style="padding:14px 18px;font-size:12px;color:#6F625A;">
        <div style="text-transform:uppercase;letter-spacing:0.06em;font-size:10px;font-weight:700;">Order Number</div>
        <div style="font-size:14px;font-weight:700;color:#3D3028;margin-top:2px;">{{ $order->order_number }}</div>
      </td>
      <td style="padding:14px 18px;font-size:12px;color:#6F625A;text-align:right;">
        <div style="text-transform:uppercase;letter-spacing:0.06em;font-size:10px;font-weight:700;">Payment ID</div>
        <div style="font-size:13px;font-weight:600;color:#3D3028;margin-top:2px;">{{ $paymentId }}</div>
      </td>
    </tr>
  </table>

  <!-- Items Table -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;margin-bottom:18px;">
    <thead>
      <tr>
        <th align="left" style="padding:10px 0;border-bottom:1px solid #E8DDD4;font-size:11px;text-transform:uppercase;letter-spacing:0.06em;color:#6F625A;">Item</th>
        <th align="right" style="padding:10px 0;border-bottom:1px solid #E8DDD4;font-size:11px;text-transform:uppercase;letter-spacing:0.06em;color:#6F625A;">Amount</th>
      </tr>
    </thead>
    <tbody>
      @foreach($order->items as $item)
        <tr>
          <td style="padding:12px 0;border-bottom:1px solid #F1E8E0;">
            <div style="font-size:14px;font-weight:600;color:#3D3028;">{{ $item->title }}</div>
            <div style="font-size:12px;color:#6F625A;margin-top:2px;">{{ $item->format }} · Qty {{ $item->quantity }}</div>
          </td>
          <td align="right" style="padding:12px 0;border-bottom:1px solid #F1E8E0;font-size:14px;font-weight:600;color:#3D3028;white-space:nowrap;">
            ₹{{ number_format((int) $item->price * (int) $item->quantity) }}
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <!-- Totals -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border-radius:16px;padding:14px 18px;margin-bottom:24px;">
    <tr>
      <td style="font-size:13px;color:#6F625A;padding:4px 0;">Subtotal</td>
      <td align="right" style="font-size:13px;color:#3D3028;padding:4px 0;">₹{{ number_format((int) $order->subtotal) }}</td>
    </tr>
    @if((int) $order->discount > 0)
      <tr>
        <td style="font-size:13px;color:#5F5C3F;padding:4px 0;">Discount {{ $order->coupon_code ? '(' . $order->coupon_code . ')' : '' }}</td>
        <td align="right" style="font-size:13px;color:#5F5C3F;padding:4px 0;">−₹{{ number_format((int) $order->discount) }}</td>
      </tr>
    @endif
    @if((int) $order->gst_amount > 0)
      <tr>
        <td style="font-size:13px;color:#6F625A;padding:4px 0;">GST (18%)</td>
        <td align="right" style="font-size:13px;color:#3D3028;padding:4px 0;">₹{{ number_format((int) $order->gst_amount) }}</td>
      </tr>
    @endif
    <tr>
      <td style="font-size:16px;font-weight:700;color:#3D3028;padding:10px 0 2px;border-top:1px dashed #DFCFC2;">Total Paid</td>
      <td align="right" style="font-size:18px;font-weight:700;color:#A9543F;padding:10px 0 2px;border-top:1px dashed #DFCFC2;">₹{{ number_format((int) $order->total) }}</td>
    </tr>
  </table>

  <div style="text-align:center;">
    <a href="{{ $ctaUrl }}" style="display:inline-block;padding:13px 30px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;">
      {{ !empty($forAdmin) ? 'Open Admin Orders' : 'Access My Downloads' }}
    </a>
    @if(empty($forAdmin))
      <p style="margin:12px 0 0;font-size:12px;color:#6F625A;">
        Private download links remain active for 30 days (up to 5 downloads per file).
      </p>
    @endif
  </div>
@endsection
