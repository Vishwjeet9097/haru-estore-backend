@extends('emails.layout', [
    'emailTitle' => $subjectLine ?? 'Vishu eStore Support',
    'badgeText' => $badgeText ?? 'Support Reply',
])

@section('content')
  <h1 style="font-family:Georgia,'Times New Roman',serif;font-size:22px;font-weight:700;color:#3D3028;margin:0 0 16px;line-height:1.3;">
    {{ $subjectLine ?? 'Hello from Vishu eStore' }}
  </h1>

  <div style="background-color:#FAF5F1;border:1px solid #EAE0D7;border-radius:18px;padding:22px 24px;font-size:15px;line-height:1.75;color:#3D3028;margin-bottom:22px;">
    {!! nl2br(e($bodyText)) !!}
  </div>

  @if(!empty($attachmentCount) && $attachmentCount > 0)
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#F3DFD6;border:1px solid #E8C9BD;color:#A9543F;font-size:12px;font-weight:600;margin-bottom:20px;">
      &#128206; {{ $attachmentCount }} file{{ $attachmentCount === 1 ? '' : 's' }} attached to this email
    </div>
  @endif

  <!-- Cute Brand Signature -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-top:1px dashed #E5D8CE;margin-top:6px;padding-top:18px;">
    <tr>
      <td width="54" valign="middle" style="padding-right:12px;">
        <img
          src="https://vishuestore.com/icon-96.png"
          alt="Vishu eStore"
          width="48"
          height="48"
          style="display:block;border-radius:14px;border:1px solid #E8DDD4;background-color:#FFFDFB;"
        />
      </td>
      <td valign="middle" style="font-size:13px;line-height:1.55;color:#6F625A;">
        <div style="font-family:Georgia,'Times New Roman',serif;font-size:16px;font-weight:700;color:#3D3028;">
          Vishu eStore Support
        </div>
        <div style="font-size:12px;color:#A9543F;font-weight:600;">
          Little things for lovely days.
        </div>
        <div style="font-size:12px;margin-top:2px;">
          <a href="mailto:support@vishuestore.com" style="color:#6F625A;text-decoration:none;">support@vishuestore.com</a>
          &nbsp;&middot;&nbsp;
          <a href="https://vishuestore.com/" style="color:#A9543F;text-decoration:none;font-weight:600;">vishuestore.com</a>
        </div>
      </td>
    </tr>
  </table>

  <div style="text-align:center;margin:24px 0 4px;">
    <a href="https://vishuestore.com/" style="display:inline-block;padding:12px 28px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;font-size:13px;font-weight:700;text-decoration:none;letter-spacing:0.01em;">
      Visit Vishu eStore &rarr;
    </a>
  </div>
@endsection
