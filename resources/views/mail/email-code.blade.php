<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#eef3f7;font-family:Arial,Helvetica,sans-serif;color:#13334c;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:16px;">
        <tr>
            <td style="padding:32px;">
                <p style="margin:0 0 8px;font-size:18px;font-weight:bold;">Hello {{ $name }},</p>
                <p style="margin:0 0 24px;color:#2a5677;">Enter this code in Nexora Tutor to verify your email:</p>
                <p style="margin:0 0 24px;font-size:34px;font-weight:bold;letter-spacing:8px;color:#13334c;">{{ $code }}</p>
                <p style="margin:0;color:#2a5677;font-size:13px;">The code works for 10 minutes. If you did not ask for it, you can ignore this email.</p>
            </td>
        </tr>
    </table>
    <p style="text-align:center;font-size:12px;color:#5b7489;">Nexora Tutor · NexoraIT</p>
</body>
</html>
