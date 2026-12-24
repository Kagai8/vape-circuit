<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light only">
    <title>@yield('title', 'Vape Circuit')</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: collapse; }
        img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
        @media only screen and (max-width: 620px) {
            .vc-email-shell { padding: 16px 10px !important; }
            .vc-email-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .vc-email-h1 { font-size: 24px !important; line-height: 30px !important; }
            .vc-stack { display: block !important; width: 100% !important; }
            .vc-right { text-align: left !important; padding-top: 4px !important; }
            .vc-btn { display: block !important; text-align: center !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#f1f5fd;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;color:#0b1e35;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f5fd;">
        <tr>
            <td align="center" class="vc-email-shell" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background-color:#ffffff;border-radius:20px;overflow:hidden;border:1px solid #dbe4f3;">
                    <tr>
                        <td class="vc-email-pad" style="background-color:#0b1e35;padding:24px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="font-size:18px;font-weight:800;letter-spacing:0.14em;color:#ffffff;text-transform:uppercase;">
                                        Vape<span style="color:#5b93ff;">&nbsp;Circuit</span>
                                    </td>
                                    <td align="right" style="font-size:11px;font-weight:700;letter-spacing:0.14em;color:#8fa3bd;text-transform:uppercase;">
                                        @yield('eyebrow', 'Order update')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="vc-email-pad" style="padding:32px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td class="vc-email-pad" style="padding:24px 32px;background-color:#f7f9fe;border-top:1px solid #e5ebf6;font-size:12px;line-height:18px;color:#6d737e;">
                            @yield('footer')
                            <p style="margin:12px 0 0;">@yield('footer_note', 'You received this email because an order was placed with Vape Circuit.')</p>
                            <p style="margin:12px 0 0;color:#465063;">Can’t find this email? Check your <strong>Spam</strong> or <strong>Junk</strong> folder and mark Vape Circuit as “Not spam” so future emails reach your inbox.</p>
                        </td>
                    </tr>
                </table>
                <p style="margin:16px 0 0;font-size:11px;line-height:16px;color:#8a93a3;">Vape Circuit &middot; Nairobi, Kenya</p>
            </td>
        </tr>
    </table>
</body>
</html>
