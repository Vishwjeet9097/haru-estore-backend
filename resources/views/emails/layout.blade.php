<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $emailTitle ?? 'Vishu eStore' }}</title>
  </head>
  <body style="margin:0;padding:0;background-color:#FAF5F1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#3D3028;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5F1;padding:32px 14px;">
      <tr>
        <td align="center">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#FFFDFB;border:1px solid #E8DDD4;border-radius:26px;overflow:hidden;box-shadow:0 16px 40px -24px rgba(61,48,40,0.28);">
            <!-- Soft Blush Ribbon Header -->
            <tr>
              <td style="background:linear-gradient(125deg,#F3DFD6 0%,#FAF5F1 55%,#E9E6DA 100%);background-color:#F3DFD6;padding:28px 32px 24px;text-align:center;border-bottom:1px dashed #DFCFC2;">
                <div style="display:inline-block;padding:6px 14px;border-radius:999px;background-color:#FFFDFB;border:1px solid #E6D9CE;color:#A9543F;font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:12px;">
                  {{ $badgeText ?? 'Vishu eStore · 하루' }}
                </div>
                <div style="font-family:Georgia,'Times New Roman',serif;font-size:32px;font-weight:700;color:#3D3028;letter-spacing:-0.01em;line-height:1.15;">
                  Haru <span style="color:#A9543F;">eStore</span>
                </div>
                <div style="font-family:Georgia,'Times New Roman',serif;font-style:italic;font-size:15px;color:#6F625A;margin-top:4px;">
                  Little things for lovely days.
                </div>
              </td>
            </tr>

            <!-- Main Content -->
            <tr>
              <td style="padding:32px 32px 28px;">
                @yield('content')
              </td>
            </tr>

            <!-- Stationery Divider & Cute Footer -->
            <tr>
              <td style="padding:0 32px;">
                <div style="border-top:1px dashed #E5D8CE;"></div>
              </td>
            </tr>
            <tr>
              <td style="padding:20px 32px 28px;text-align:center;font-size:12px;line-height:1.6;color:#6F625A;">
                <div style="font-weight:600;color:#3D3028;margin-bottom:4px;">
                  With warm paper wishes, Vishu eStore (하루)
                </div>
                <div>
                  Need help? Reply or write to
                  <a href="mailto:{{ config('mail.from.address', 'hello@harupaper.in') }}" style="color:#A9543F;text-decoration:none;font-weight:600;">
                    {{ config('mail.from.address', 'hello@harupaper.in') }}
                  </a>
                </div>
                <div style="font-size:11px;color:#94857C;margin-top:8px;">
                  © {{ date('Y') }} Haru Digital Stationery Studio · Bengaluru, India
                </div>
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
