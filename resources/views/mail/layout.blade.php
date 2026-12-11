{{--
    The public site's look, translated to what mail clients can render:
    tables and inline styles only, no SVG (Gmail drops it), so the logos are
    PNGs embedded in the message (public/assets/img/mail, made from the SVGs
    in public/assets/img/logo). Mint wash and white card with an emerald-100
    border like the home's contact block, emerald-600 button like .btn-primary,
    emerald-900 footer like the site's.

    Sections: preheader (inbox preview line), badge, content (inside the
    card) and after (small print under the card). Each mail passes
    siteUrl and phones (App\Mail\BrandedMail).
--}}
@php
    $font = "Inter,-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>IDEAL.10</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        @media (max-width: 520px) {
            .px { padding-left: 24px !important; padding-right: 24px !important; }
            .stack td { display: block !important; width: 100% !important; box-sizing: border-box !important; text-align: left !important; }
            .cred { padding-left: 14px !important; padding-right: 14px !important; }
            .stack .help { padding-top: 0 !important; }
            .code { font-size: 17px !important; letter-spacing: 1px !important; padding: 7px 10px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#ecfdf5;font-family:{{ $font }};color:#0f172a;-webkit-font-smoothing:antialiased;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">@yield('preheader')</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ecfdf5;">
        <tr>
            <td align="center" style="padding:40px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                    {{-- Logo, on the mint wash like the site's header. --}}
                    <tr>
                        <td align="center" style="padding:0 0 28px;">
                            <a href="{{ $siteUrl }}" style="text-decoration:none;">
                                <img src="{{ $message->embed(public_path('assets/img/mail/logo.png')) }}" alt="IDEAL.10" height="40" style="display:block;height:40px;width:auto;border:0;">
                            </a>
                        </td>
                    </tr>

                    {{-- Card. --}}
                    <tr>
                        <td style="background:#ffffff;border:1px solid #d1fae5;border-radius:24px;box-shadow:0 10px 30px -12px rgba(6,78,59,.15);">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td class="px" style="padding:40px 40px 0;">
                                        {{-- Pill, like the home hero's badge. --}}
                                        <table role="presentation" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:999px;padding:6px 14px;font-size:12px;font-weight:600;color:#047857;">
                                                    <span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:#10b981;vertical-align:middle;margin-right:6px;"></span>@yield('badge')
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                @yield('content')
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:20px 24px 28px;font-size:12px;line-height:18px;color:#64748b;">
                            @yield('after')
                        </td>
                    </tr>

                    {{-- Footer, like the site's. --}}
                    <tr>
                        <td style="background:#064e3b;border-radius:24px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr class="stack">
                                    <td class="px" valign="top" style="padding:28px 0 24px 32px;">
                                        <img src="{{ $message->embed(public_path('assets/img/mail/logo-blanco.png')) }}" alt="IDEAL.10" height="28" style="display:block;height:28px;width:auto;border:0;">
                                        <p style="margin:12px 0 0;font-size:12px;line-height:19px;color:#a7f3d0;">{{ __('Soluciones administrativas, financieras y de soporte para entidades públicas territoriales de Colombia.') }}</p>
                                    </td>
                                    @if ($phones->isNotEmpty())
                                        <td class="px help" valign="top" align="right" style="padding:28px 32px 24px 16px;white-space:nowrap;">
                                            <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#34d399;">{{ __('¿Necesitas ayuda?') }}</p>
                                            @foreach ($phones as $phone)
                                                <a href="{{ $phone['href'] }}" style="display:block;font-size:13px;line-height:22px;color:#a7f3d0;text-decoration:none;">{{ $phone['number'] }}</a>
                                            @endforeach
                                        </td>
                                    @endif
                                </tr>
                                <tr>
                                    <td colspan="2" class="px" style="padding:14px 32px;border-top:1px solid #065f46;font-size:12px;color:#10b981;">
                                        © {{ now()->year }} <a href="{{ $siteUrl }}" style="color:#34d399;text-decoration:none;">Ideal S.A.S</a> · Villavicencio, Meta
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
