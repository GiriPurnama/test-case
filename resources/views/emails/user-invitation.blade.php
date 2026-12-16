<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Undangan Bergabung</title>
</head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
        <div style="background:#1e3a5f;color:#ffffff;padding:20px 24px;">
            <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.75;">TestFlow UAT</div>
            <h1 style="margin:6px 0 2px;font-size:18px;">Undangan bergabung</h1>
        </div>
        <div style="padding:20px 24px;">
            <p style="font-size:13px;color:#475569;margin:0 0 12px;">
                Halo <strong>{{ $user->name }}</strong>, Anda diundang bergabung dengan peran <strong>{{ $user->roleLabel() }}</strong>.
            </p>
            <p style="font-size:13px;color:#475569;margin:0 0 12px;">Buat password Anda melalui tautan berikut. Tautan berlaku 7 hari.</p>
            <p style="margin:18px 0 0;">
                <a href="{{ $url }}" style="display:inline-block;background:#1e3a5f;color:#ffffff;text-decoration:none;padding:9px 16px;border-radius:6px;font-size:13px;">Terima Undangan</a>
            </p>
            <p style="font-size:11px;color:#94a3b8;margin:22px 0 0;">Email ini dikirim otomatis oleh aplikasi TestFlow UAT.</p>
        </div>
    </div>
</body>
</html>
