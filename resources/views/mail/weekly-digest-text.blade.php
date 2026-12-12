{{-- The plain-text part: every figure of the HTML part as text, with no markup or escapes. --}}
{!! (new \Capell\DashboardReports\Support\Dashboard\WeeklyDigestMailView($digest, plainText: true, siteName: $siteName ?? null))->toPlainText() !!}
