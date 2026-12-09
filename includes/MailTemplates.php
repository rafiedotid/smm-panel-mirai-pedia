<?php

declare(strict_types=1);

function mailTemplate(string $title, string $bodyHtml, string $ctaUrl = '', string $ctaLabel = ''): string
{
    $siteName = e((string) setting('site_name', 'SMM Panel'));
    $year = date('Y');

    $cta = '';
    if ($ctaUrl !== '' && $ctaLabel !== '') {
        $cta = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px auto 8px;"><tr><td style="border-radius:8px;background:#6879ef;padding:12px 28px;"><a href="' . e($ctaUrl) . '" style="color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;">' . e($ctaLabel) . '</a></td></tr></table>';
    }

    return '<!DOCTYPE html>
<html lang="id">
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);">
        <tr><td style="background:#6879ef;padding:20px 28px;color:#ffffff;">
          <div style="font-size:18px;font-weight:700;">' . $siteName . '</div>
        </td></tr>
        <tr><td style="padding:28px;color:#374151;font-size:14px;line-height:1.7;">
          <div style="font-size:20px;font-weight:700;color:#111827;margin-bottom:12px;">' . e($title) . '</div>
          ' . $bodyHtml . $cta . '
        </td></tr>
        <tr><td style="padding:16px 28px;background:#f9fafb;color:#9ca3af;font-size:12px;border-top:1px solid #e5e7eb;">
          &copy; ' . $year . ' ' . $siteName . '. Email ini dikirim otomatis, mohon jangan balas langsung.
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>';
}
