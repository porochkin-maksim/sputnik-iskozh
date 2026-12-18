<?php declare(strict_types=1);

namespace App\Http\Controllers\Admin\Billing;

use Core\Domains\Billing\BillingDecimal;
use App\Http\Controllers\Controller;
use App\Http\Requests\DefaultRequest;
use App\Http\Resources\Admin\Claims\ClaimResource;
use App\Http\Resources\Admin\Claims\ClaimsListResource;
use App\Http\Resources\Admin\Claims\ServicesListResource;
use App\Http\Resources\Common\SelectResource;
use App\Support\HistoryChangesRoute;
use Core\App\Billing\Allocation\ReverseAllocationCommand;
use Core\App\Billing\Claim\DeleteClaimCommand;
use Core\App\Billing\Claim\GetFormDataCommand;
use Core\App\Billing\Claim\GetListCommand;
use Core\App\Billing\Claim\SaveCommand;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Period\PeriodGate;
use Core\Domains\HistoryChanges\HistoryType;
use Illuminate\Http\JsonResponse;
use lc;

class ClaimController extends Controller
{

    public function __construct(
        private readonly ClaimService            $claimService,
        private readonly GetFormDataCommand      $getFormDataCommand,
        private readonly GetListCommand          $getListCommand,
        private readonly SaveCommand             $saveCommand,
        private readonly InvoiceService          $invoiceService,
        private readonly DeleteClaimCommand      $deleteClaimCommand,
        private readonly ReverseAllocationCommand $reverseAllocationCommand,
        private readonly RecalcClaimsPaidCommand $recalcClaimsPaidCommand,
        private readonly PeriodGate              $periodGate,
    )
    {
    }

    // vue: resources/js/components/admin/invoices/claims/ClaimBlock.vue
    // vue: resources/js/components/admin/invoices/claims/claim-block/ClaimEditor.vue
    public function create(int $invoiceId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::CLAIMS_EDIT)) {
            abort(403);
        }
        $this->assertNotClosedByInvoiceId($invoiceId);

        $formData = $this->getFormDataCommand->create($invoiceId);
        if ($formData === null) {
            abort(412);
        }

        return response()->json([
            'servicesSelect' => new SelectResource($formData->servicesSelect),
            'claim'          => new ClaimResource($formData->claim),
            'services'       => new ServicesListResource($formData->services),
        ]);
    }

    // vue: resources/js/components/admin/invoices/claims/ClaimBlock.vue
    // vue: resources/js/components/admin/invoices/claims/claim-block/ClaimEditor.vue
    public function get(int $invoiceId, int $claimId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::CLAIMS_VIEW)) {
            abort(403);
        }
        if ( ! $invoiceId || ! $claimId) {
            abort(412);
        }

        $formData = $this->getFormDataCommand->get($invoiceId, $claimId);
        if ($formData === null) {
            abort(412);
        }

        return response()->json([
            'servicesSelect' => new SelectResource($formData->servicesSelect),
            'claim'          => new ClaimResource($formData->claim),
            'services'       => new ServicesListResource($formData->services),
        ]);
    }

    // vue: resources/js/components/admin/invoices/claims/ClaimBlock.vue
    // vue: resources/js/components/admin/invoices/claims/claim-block/ClaimEditor.vue
    public function save(int $invoiceId, DefaultRequest $request): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::CLAIMS_EDIT)) {
            abort(403);
        }
        $this->assertNotClosedByInvoiceId($invoiceId);

        if ($request->getIntOrNull('invoice_id') !== $invoiceId) {
            abort(422, 'Счёт начисления не совпадает с выбранным счётом');
        }
        $claim = $this->saveCommand->execute(
            id       : $request->getIntOrNull('id'),
            invoiceId: $invoiceId,
            serviceId: $request->getIntOrNull('service_id'),
            tariff   : BillingDecimal::input($request->input('tariff'), 'tariff', 6),
            cost     : BillingDecimal::input($request->input('cost'), 'cost'),
            name     : $request->getStringOrNull('name'),
            quantity : BillingDecimal::input($request->input('quantity'), 'quantity', 6),
        );

        if ($claim === null) {
            abort(404);
        }

        return response()->json([
            'claim' => new ClaimResource($claim),
        ]);
    }

    // vue: resources/js/components/admin/invoices/claims/ClaimsList.vue
    // vue: resources/js/components/admin/invoices/claims/ClaimRow.vue
    public function list(int $invoiceId): JsonResponse
    {
        $roleDecorator = lc::roleDecorator();

        if ( ! $roleDecorator->can(PermissionEnum::CLAIMS_VIEW)) {
            abort(403);
        }

        $claims = $this->getListCommand->execute($invoiceId);
        if ($claims === null) {
            abort(412);
        }

        $invoice      = $this->invoiceService->search(
            new InvoiceSearcher()->setId($invoiceId)->setWithPeriod(),
        )->getItems()->first();
        $locked = ! $invoice || $invoice->isLocked();

        return response()->json([
            'claims'     => new ClaimsListResource($claims),
            'historyUrl' => HistoryChangesRoute::make(
                type         : HistoryType::INVOICE,
                referenceType: HistoryType::CLAIM,
            ),
            'actions'    => [
                'view' => $roleDecorator->can(PermissionEnum::CLAIMS_VIEW),
                'edit' => $roleDecorator->can(PermissionEnum::CLAIMS_EDIT) && ! $locked,
                'drop' => $roleDecorator->can(PermissionEnum::CLAIMS_DROP) && ! $locked,
            ],
        ]);
    }

    public function delete(int $invoiceId, int $id): bool
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::CLAIMS_DROP)) {
            abort(403);
        }

        $this->assertNotClosedByInvoiceId($invoiceId);

        return $this->deleteClaimCommand->execute($id, $invoiceId);
    }

    public function resetPaid(int $invoiceId, int $id): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::CLAIMS_EDIT)) {
            abort(403);
        }
        $this->assertNotClosedByInvoiceId($invoiceId);

        $claim = $this->claimService->getById($id);
        if ( ! $claim || $claim->getInvoiceId() !== $invoiceId) {
            return response()->json(['message' => 'Услуга не найдена'], 404);
        }

        $this->reverseAllocationCommand->forClaim($id, lc::user()->getId());

        $this->recalcClaimsPaidCommand->execute($invoiceId, redistribute: false);

        return response()->json(['success' => true]);
    }

    private function assertNotClosedByInvoiceId(int $invoiceId): void
    {
        $invoice = $this->invoiceService->search(
            new InvoiceSearcher()->setId($invoiceId)->setWithPeriod(),
        )->getItems()->first();
        $period  = $invoice?->getPeriod();
        if ($period) {
            $this->periodGate->assertNotClosed($period->getId());
        }
    }
}
