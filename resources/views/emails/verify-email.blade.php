@extends('emails.layout')

@section('content')
  <div style="text-align:center;margin-bottom:22px;">
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#F3DFD6;border:1px solid #E8CFC4;color:#A9543F;font-size:12px;font-weight:700;margin-bottom:14px;">
      Welcome to the Paper Studio
    </div>
    <h1 style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:27px;font-weight:700;color:#3D3028;line-height:1.25;">
      Hello, {{ $user->name }}!
    </h1>
    <p style="margin:10px auto 0;max-width:460px;font-size:14px;line-height:1.65;color:#6F625A;">
      We are so happy you joined <strong>Vishu eStore</strong>. Please confirm your email address to keep your purchased PDFs, 2027 calendars, and invoices safe inside your account.
    </p>
  </div>

  <!-- Soft Cute Highlights Box -->
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;border:1px dashed #DFCFC2;border-radius:18px;margin-bottom:24px;">
    <tr>
      <td style="padding:18px 22px;font-size:13px;line-height:1.7;color:#3D3028;">
        <div style="font-weight:700;color:#A9543F;margin-bottom:6px;">What awaits inside your Vishu eStore shelf:</div>
        <div>&#10003;&nbsp; Instant A4 &amp; US Letter printable PDF downloads</div>
        <div>&#10003;&nbsp; Order history, download links &amp; optional GST invoices</div>
        <div>&#10003;&nbsp; Calm, screen-free planners &amp; bilingual kids’ learning sheets</div>
      </td>
    </tr>
  </table>

  <div style="text-align:center;margin-bottom:22px;">
    <a href="{{ $verifyUrl }}" style="display:inline-block;padding:14px 34px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:600;">
      Verify My Email
    </a>
    <p style="margin:12px 0 0;font-size:12px;color:#6F625A;">
      This verification link stays active for 24 hours.
    </p>
  </div>

  <div style="background-color:#F7F1EB;border-radius:14px;padding:12px 14px;font-size:11px;line-height:1.5;color:#6F625A;word-break:break-all;">
    If the button does not work, copy and paste this link into your browser:<br />
    <a href="{{ $verifyUrl }}" style="color:#A9543F;">{{ $verifyUrl }}</a>
  </div>
@endsection
