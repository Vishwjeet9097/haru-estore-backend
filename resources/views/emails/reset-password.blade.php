@extends('emails.layout')

@section('content')
  <div style="text-align:center;margin-bottom:22px;">
    <div style="display:inline-block;padding:8px 16px;border-radius:999px;background-color:#F3DFD6;border:1px solid #E8CFC4;color:#A9543F;font-size:12px;font-weight:700;margin-bottom:14px;">
      Password Reset Request
    </div>
    <h1 style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:27px;font-weight:700;color:#3D3028;line-height:1.25;">
      No worries, {{ $user->name }}!
    </h1>
    <p style="margin:10px auto 0;max-width:460px;font-size:14px;line-height:1.65;color:#6F625A;">
      We received a request to reset the password for your <strong>Vishu eStore</strong> account. Click the button below to choose a new password.
    </p>
  </div>

  <div style="text-align:center;margin-bottom:22px;">
    <a href="{{ $resetUrl }}" style="display:inline-block;padding:14px 34px;border-radius:999px;background-color:#A9543F;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:600;">
      Reset My Password
    </a>
    <p style="margin:12px 0 0;font-size:12px;color:#6F625A;">
      This link stays active for 60 minutes. If you didn&apos;t request this, you can safely ignore this email.
    </p>
  </div>

  <div style="background-color:#F7F1EB;border-radius:14px;padding:12px 14px;font-size:11px;line-height:1.5;color:#6F625A;word-break:break-all;">
    If the button does not work, copy and paste this link into your browser:<br />
    <a href="{{ $resetUrl }}" style="color:#A9543F;">{{ $resetUrl }}</a>
  </div>
@endsection
