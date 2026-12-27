@extends('emails.layout', [
    'emailTitle' => 'New Contact Us Message — ' . ($ticketSubject ?? 'Enquiry'),
    'badgeText' => 'New Contact Message',
])

@section('content')
  <h1 style="font-family:Georgia,'Times New Roman',serif;font-size:21px;font-weight:700;color:#3D3028;margin:0 0 14px;line-height:1.3;">
    {{ $ticketSubject }}
  </h1>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border:1px solid #EAE0D7;border-radius:16px;margin-bottom:18px;">
    <tr>
      <td style="padding:14px 18px;font-size:13px;line-height:1.75;color:#3D3028;">
        <div><strong style="color:#6F625A;">From:</strong> {{ $senderName }} &lt;<a href="mailto:{{ $senderEmail }}" style="color:#A9543F;text-decoration:none;">{{ $senderEmail }}</a>&gt;</div>
        @if(!empty($orderRef))
          <div><strong style="color:#6F625A;">Order Ref:</strong> <span style="font-weight:600;color:#3D3028;">{{ $orderRef }}</span></div>
        @endif
        <div><strong style="color:#6F625A;">Date:</strong> {{ $dateLabel }}</div>
      </td>
    </tr>
  </table>

  <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#6F625A;margin-bottom:8px;">
    Message
  </div>
  <div style="background-color:#FFFDFB;border:1px dashed #DFCFC2;border-radius:16px;padding:18px 20px;font-size:14px;line-height:1.7;color:#3D3028;margin-bottom:22px;">
    {!! nl2br(e($messageBody)) !!}
  </div>

  <div style="text-align:center;">
    <a href="mailto:{{ $senderEmail }}?subject={{ rawurlencode('Re: ' . $ticketSubject) }}" style="display:inline-block;padding:12px 26px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;font-size:13px;font-weight:700;text-decoration:none;">
      Reply to {{ $senderName }} &rarr;
    </a>
  </div>
@endsection
