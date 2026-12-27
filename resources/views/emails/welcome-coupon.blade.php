@extends('emails.layout')

@section('content')
  <div style="text-align:center;margin-bottom:22px;">
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#F3DFD6;border:1px solid #E8CFC4;color:#A9543F;font-size:12px;font-weight:700;margin-bottom:14px;">
      A little welcome gift from Vishu eStore
    </div>
    <h1 style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:28px;font-weight:700;color:#3D3028;line-height:1.25;">
      {{ $coupon->discount_percent }}% Off Your First Order!
    </h1>
    <p style="margin:10px auto 0;max-width:460px;font-size:14px;line-height:1.65;color:#6F625A;">
      Thank you for visiting <strong>Vishu eStore</strong>! Here is your personal first-time welcome coupon to bring calm planners, 2027 calendars, and cozy printables to your desk.
    </p>
  </div>

  <!-- Highlighted Coupon Ticket Card -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border:2px dashed #A9543F;border-radius:20px;margin-bottom:22px;">
    <tr>
      <td style="padding:24px 20px;text-align:center;">
        <div style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#6F625A;margin-bottom:8px;">
          Your One-Time Welcome Code
        </div>
        <div style="display:inline-block;padding:12px 28px;border-radius:14px;background-color:#FFFFFF;border:1px solid #E8CFC4;font-family:'Courier New',monospace;font-size:26px;font-weight:700;letter-spacing:3px;color:#A9543F;">
          {{ $coupon->code }}
        </div>
        <div style="margin-top:12px;font-size:13px;color:#3D3028;">
          <strong>{{ $coupon->discount_percent }}% off</strong>
          @if($coupon->min_order > 0)
            on orders of <strong>&#8377;{{ number_format($coupon->min_order) }}</strong> or more
          @else
            with no minimum order
          @endif
        </div>
        <div style="margin-top:4px;font-size:12px;color:#6F625A;">
          Valid once per first-time customer
          @if($coupon->ends_at)
            &middot; Expires {{ $coupon->ends_at->copy()->timezone('Asia/Kolkata')->format('d M Y') }}
          @endif
        </div>
      </td>
    </tr>
  </table>

  <div style="text-align:center;margin-bottom:20px;">
    <a href="{{ $ctaUrl }}" style="display:inline-block;padding:14px 36px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:600;">
      Shop Printables &amp; Apply Code
    </a>
  </div>

  <p style="margin:0;text-align:center;font-size:12px;line-height:1.6;color:#6F625A;">
    Simply enter <strong>{{ $coupon->code }}</strong> at checkout in your bag. Happy planning!
  </p>
@endsection
