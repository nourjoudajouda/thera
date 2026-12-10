<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إعادة تعيين كلمة المرور | ثييرا</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f7fb;color:#17263d;font-family:Tahoma,Arial,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#f4f7fb">
    <tr>
        <td align="center" style="padding:24px 12px">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#ffffff" style="max-width:560px;border:1px solid #dce6ef;border-radius:16px;border-collapse:separate">
                <tr>
                    <td align="center" bgcolor="#142038" style="background-color:#142038;border-radius:15px 15px 0 0;border-bottom:4px solid #00a7ea">
                        <img src="{{ $message->embed(public_path('images/doctor/thera-logo.png')) }}" alt="THERA" width="300" style="display:block;width:100%;max-width:300px;height:auto;margin:0 auto;color:#ffffff;font-size:24px;font-weight:bold">
                    </td>
                </tr>
                <tr>
                    <td align="right" dir="rtl" style="padding:30px 24px 24px">
                        <h1 style="margin:0 0 14px;color:#142038;font-size:24px;line-height:1.5">إعادة تعيين كلمة المرور</h1>
                        <p style="margin:0 0 22px;font-size:16px;line-height:1.8">تلقّينا طلبًا لإعادة تعيين كلمة المرور لحسابك كطبيب على ثييرا. اضغط على الزر لاختيار كلمة مرور جديدة.</p>
                        <table role="presentation" cellspacing="0" cellpadding="0">
                            <tr>
                                <td align="center" bgcolor="#0466c8" style="background-color:#0466c8;border-radius:8px;mso-padding-alt:12px 18px">
                                    <a href="{{ $resetUrl }}" style="display:inline-block;padding:12px 18px;color:#ffffff;font-size:16px;font-weight:bold;line-height:1.5;text-decoration:none">إعادة تعيين كلمة المرور</a>
                                </td>
                            </tr>
                        </table>
                        <p style="margin:20px 0 0;color:#40546c;font-size:14px;line-height:1.8">تنتهي صلاحية الرابط بعد {{ $expiresInMinutes }} دقيقة.</p>
                    </td>
                </tr>
                <tr>
                    <td align="right" dir="rtl" bgcolor="#edf6ff" style="padding:16px 24px;background-color:#edf6ff;border-radius:0 0 15px 15px;color:#40546c;font-size:14px;line-height:1.8">
                        إذا لم تطلب إعادة تعيين كلمة المرور، يمكنك تجاهل هذه الرسالة.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
