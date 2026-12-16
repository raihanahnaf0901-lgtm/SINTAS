<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Kode Verifikasi SINTAS</title></head>
<body style="font-family: Arial, sans-serif; color: #1e293b; line-height: 1.6;">
    <h1 style="font-size: 22px;">SINTAS</h1>
    <p>Halo, {{ $recipientName }}!</p>
    <p>Gunakan kode berikut untuk {{ strtolower($purposeLabel) }} akun SINTAS:</p>
    <p style="font-size: 28px; font-weight: bold; letter-spacing: 6px;">{{ $code }}</p>
    <p>Kode berlaku {{ $minutes }} menit dan hanya dapat digunakan sekali.</p>
    <p>Jangan bagikan kode ini kepada siapa pun. Abaikan email ini jika Anda tidak meminta kode verifikasi.</p>
</body>
</html>
