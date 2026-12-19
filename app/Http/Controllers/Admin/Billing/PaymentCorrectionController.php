<?php declare(strict_types=1);

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use Core\App\Billing\Allocation\ReallocateCommand;
use Core\App\Billing\Allocation\ReverseAllocationCommand;
use Core\App\Billing\Payment\RecordPaymentDebitCommand;
use Core\App\Billing\Payment\ReissuePaymentCommand;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Billing\Kopecks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use lc;

class PaymentCorrectionController extends Controller
{
    public function __invoke(
        Request $request,
        int $paymentId,
        ReallocateCommand $reallocate,
        ReverseAllocationCommand $reverse,
        RecordPaymentDebitCommand $debit,
        ReissuePaymentCommand $reissue,
    ): JsonResponse
    {
        $access = lc::roleDecorator();
        abort_unless($access->can(PermissionEnum::PAYMENTS_EDIT) && $access->can(PermissionEnum::PAYMENTS_VIEW), 403);

        $data = $request->validate([
            'kind'         => ['required', 'in:reallocate,reversal,refund,cancellation,reissue'],
            'invoiceId'    => ['required_if:kind,reissue', 'integer', 'min:1'],
            'number'       => ['required_if:kind,reissue', 'string', 'max:255'],
            'allocationId' => ['required_if:kind,reallocate,reversal', 'integer', 'min:1'],
            'targetId'     => ['required_if:kind,reallocate', 'integer', 'min:1'],
            'reason'       => ['required', 'string', 'max:255'],
            'reference'    => ['required_if:kind,refund,cancellation', 'string', 'max:255'],
            'amount'       => ['required_if:kind,refund,cancellation', 'integer', 'min:1', 'max:999999999999999'],
            'expectedFree' => ['required_if:kind,refund,cancellation', 'integer', 'min:0', 'max:999999999999999'],
            'expectedTargetRemaining' => ['sometimes', 'integer', 'min:0', 'max:999999999999999'],
            'expectedAmount' => ['sometimes', 'integer', 'min:1', 'max:999999999999999'],
            'expectedCost' => ['sometimes', 'integer', 'min:1', 'max:999999999999999'],
        ]);
        $actor = lc::user()->getId();
        match ($data['kind']) {
            'reissue' => $reissue->execute(
                $paymentId, (int) $data['invoiceId'], $data['number'], $data['reason'], $actor,
                isset($data['expectedFree']) ? (int) $data['expectedFree'] : null,
                isset($data['expectedCost']) ? (int) $data['expectedCost'] : null,
            ),
            'reallocate' => $reallocate->execute(
                (int) $data['allocationId'], (int) $data['targetId'], $data['reason'], $actor, $paymentId,
                isset($data['expectedFree']) ? (int) $data['expectedFree'] : null,
                isset($data['expectedTargetRemaining']) ? (int) $data['expectedTargetRemaining'] : null,
                isset($data['expectedAmount']) ? (int) $data['expectedAmount'] : null,
            ),
            'reversal' => $reverse->execute(
                (int) $data['allocationId'], $actor, $paymentId, $data['reason'],
                isset($data['expectedFree']) ? (int) $data['expectedFree'] : null,
                isset($data['expectedAmount']) ? (int) $data['expectedAmount'] : null,
            ),
            default => $debit->execute(
                $paymentId, $data['kind'], Kopecks::rubles((int) $data['amount']),
                $data['reference'], $data['reason'], $actor, (int) $data['expectedFree'],
            ),
        };

        return response()->json(true);
    }
}
