<?php

namespace App\\Http\\Controllers;

use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Support\\Facades\\Log;

class DeployController extends Controller
{
    public function request(): RedirectResponse
    {
        $requestFile = dirname(base_path()) . DIRECTORY_SEPARATOR . '.cosmetic-deploy-request';

        try {
            $handle = @fopen($requestFile, 'x');

            if ($handle === false) {
                return back()->withErrors([
                    'deploy' => 'یک درخواست انتشار از قبل ثبت شده یا فایل درخواست در دسترس نیست.',
                ]);
            }

            $written = fwrite($handle, now()->toIso8601String());
            fclose($handle);

            if ($written === false) {
                @unlink($requestFile);

                return back()->withErrors([
                    'deploy' => 'ثبت درخواست انتشار ناموفق بود. مجدداً تلاش کن.',
                ]);
            }

            Log::warning('Deployment request created by superadmin.', [
                'user_id' => auth()->id(),
                'requested_at' => now()->toIso8601String(),
            ]);

            return back()->with('success', 'درخواست دیپلوی با موفقیت ثبت شد. اجرای انتشار توسط سرویس دیپلوی انجام می‌شود.');
        } catch (\\Throwable $exception) {
            Log::error('Could not create deployment request.', [
                'user_id' => auth()->id(),
                'exception' => $exception->getMessage(),
            ]);

            return back()->withErrors([
                'deploy' => 'خطا در ثبت درخواست دیپلوی؛ گزارش خطا در لاگ سرور ثبت شد.',
            ]);
        }
    }
}
