<?php declare(strict_types=1);

namespace App\Http\Controllers\Public\Requests;

use App\Http\Controllers\Controller;
use Core\App\Billing\Acquiring\CreatePaymentLinkCommand;
use Core\Domains\Billing\Acquiring\Exceptions\ProviderProcessException;
use Core\Domains\Billing\BillingDecimal;
use Core\Exceptions\ValidationException;
use lc;

class AcquringController extends Controller
{
    public function __construct(
        private readonly CreatePaymentLinkCommand $command,
    )
    {
    }

    public function create(int $invoiceId, string $amount)
    {
        try {
            $link = $this->command->execute($invoiceId, BillingDecimal::input($amount, 'amount'), lc::user()->getId());

            if ($link === null) {
                return back()->with('error', 'Invoice not found');
            }

            return redirect($link);
        } catch (ProviderProcessException|ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
