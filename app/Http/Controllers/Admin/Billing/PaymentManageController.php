<?php declare(strict_types=1);

namespace App\Http\Controllers\Admin\Billing;

use Core\Domains\Billing\BillingDecimal;
use Core\Domains\Billing\Kopecks;
use App\Exports\PaymentsExport\PaymentsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\DefaultRequest;
use App\Http\Resources\Admin\Allocations\AllocationResource;
use App\Http\Resources\Admin\Allocations\PaymentFreeAmountResource;
use App\Http\Resources\Admin\Invoices\InvoicesSelectResource;
use App\Http\Resources\Admin\Payments\PaymentResource;
use App\Http\Resources\Admin\Payments\PaymentsListResource;
use App\Http\Resources\Admin\Periods\PeriodsSelectResource;
use App\Http\Resources\Common\AccountsSelectResource;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Support\HistoryChangesRoute;
use Carbon\Carbon;
use Core\App\Billing\Allocation\AllocateAllCommand;
use Core\App\Billing\Allocation\AllocateCommand;
use Core\App\Billing\Invoice\RecalcClaimsPaidCommand;
use Core\App\Billing\Payment\DeletePaymentCommand;
use Core\App\Billing\Payment\GetPaymentHistoryCommand;
use Core\App\Billing\Payment\LinkPaymentCommand;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Account\AccountIdEnum;
use Core\Domains\Account\AccountService;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\BalanceService;
use Core\Domains\Billing\Claim\ClaimSearcher;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentFileService;
use Core\Domains\Billing\Payment\PaymentGate;
use Core\Domains\Billing\Payment\PaymentSearcher;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Period\PeriodGate;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\HistoryChanges\HistoryType;
use Core\Exceptions\ValidationException;
use Core\Repositories\SearcherInterface;
use Illuminate\Http\JsonResponse;
use lc;
use Maatwebsite\Excel\Facades\Excel;

class PaymentManageController extends Controller
{
    public function __construct(
        private readonly PaymentFactory            $paymentFactory,
        private readonly PaymentService            $paymentService,
        private readonly PaymentFileService        $fileService,
        private readonly PaymentGate               $paymentGate,
        private readonly InvoiceService            $invoiceService,
        private readonly AccountService            $accountService,
        private readonly PeriodService             $periodService,
        private readonly PeriodGate                $periodGate,
        private readonly LinkPaymentCommand        $linkPaymentCommand,
        private readonly BalanceService            $balanceService,
        private readonly AllocationRepositoryInterface $allocationRepository,
        private readonly ClaimService              $claimService,
        private readonly AllocateCommand           $allocateCommand,
        private readonly AllocateAllCommand        $allocateAllCommand,
        private readonly RecalcClaimsPaidCommand   $recalcClaimsPaidCommand,
        private readonly DeletePaymentCommand        $deletePaymentCommand,
        private readonly GetPaymentHistoryCommand    $getPaymentHistoryCommand,
    )
    {
    }

    public function index()
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        return view('pages.admin.billing.payments');
    }

    public function list(DefaultRequest $request, ?int $invoiceId = null): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        $searcher = new PaymentSearcher()
            ->setWithAccount()
            ->setWithFiles()
            ->setSortOrderProperty(Payment::ID, SearcherInterface::SORT_ORDER_DESC)
            ->addWhere(Payment::ACCOUNT_ID, SearcherInterface::IS_NOT, AccountIdEnum::SNT->value)
            ->setLimit(50)
        ;

        $invoiceId ??= $request->getIntOrNull('invoice_id');
        $accountId = $request->getIntOrNull('account_id');

        if ($invoiceId) {
            $searcher->setInvoiceId($invoiceId);
        }
        elseif ($accountId) {
            $searcher->setAccountId($accountId);
        }
        else {
            $searcher->setNewPayments();
        }

        $payments = $this->paymentService->search($searcher);

        if ($invoiceId) {
            $invoice = $this->fetchInvoice($invoiceId);
            $payments->setItems($payments->getItems()->map(function ($payment) use ($invoice) {
                return $payment->setInvoice($invoice);
            }));
        }

        // рассчитываем распределённые и нераспределённые суммы по каждому платежу
        $paymentItems = $payments->getItems();
        $paymentIds   = array_values(array_filter($paymentItems->map(fn($p) => $p->getId())->toArray()));
        if ($paymentIds !== []) {
            $allocatedByPayment = $this->allocationRepository->getActiveAllocatedSumsByPaymentIds($paymentIds);

            $paymentItems = $paymentItems->map(function ($payment) use ($allocatedByPayment) {
                $allocated = $allocatedByPayment[$payment->getId()] ?? 0.0;

                return $payment
                    ->setAllocatedSum($allocated)
                    ->setUnallocatedSum($payment->isVerified() ? round((float) $payment->getNetCost() - $allocated, 2) : 0.0)
                ;
            });
        }

        return response()->json([
            'payments'   => new PaymentsListResource($paymentItems),
            'historyUrl' => HistoryChangesRoute::make(
                type         : HistoryType::INVOICE,
                referenceType: HistoryType::PAYMENT,
            ),
            'actions'    => [
                'view' => lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW),
                'edit' => lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT),
                'drop' => lc::roleDecorator()->can(PermissionEnum::PAYMENTS_DROP),
            ],
        ]);
    }

    public function export(DefaultRequest $request)
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        $date = $request->getStringOrNull('date');
        if ( ! $date) {
            abort(422, 'Укажите дату');
        }

        $searcher = new PaymentSearcher()
            ->setWithAccount()
            ->addWhere(Payment::PAID_AT, SearcherInterface::EQUALS, $date)
            ->setSortOrderProperty(Payment::PAID_AT, SearcherInterface::SORT_ORDER_DESC)
        ;

        $payments = $this->paymentService->search($searcher)->getItems();

        $data = $payments->map(fn(PaymentEntity $p) => [
            'id'             => $p->getId(),
            'account_number' => $p->getAccountNumber(),
            'cost'           => $p->getCost(),
            'paid_at'        => $p->getPaidAt()?->format('d.m.Y'),
            'created_at'     => $p->getCreatedAt()?->format('d.m.Y H:i'),
            'verified'       => $p->isVerified(),
            'moderated'      => $p->isModerated(),
            'comment'        => $p->getComment(),
        ])->toArray();

        return Excel::download(new PaymentsExport($data), sprintf('платежи-%s.xlsx', $date));
    }

    public function create(DefaultRequest $request, ?int $invoiceId = null): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        $accountId = $request->getIntOrNull('account_id');

        $payment = $this->paymentFactory->makeDefault()
            ->setPaidAt(Carbon::now())
            ->setAccountId($accountId)
        ;

        return response()->json([
            'payment'  => new PaymentResource($payment),
            'accounts' => new AccountsSelectResource($this->accountService->getAllSorted(), false),
            'periods'  => new PeriodsSelectResource($this->periodService->getOpenPeriods()),
        ]);
    }

    public function get(int $paymentId, ?int $invoiceId = null): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }
        if ( ! $paymentId) {
            abort(412);
        }

        $payment = $this->paymentService->search(
            new PaymentSearcher()
                ->setId($paymentId)
                ->setWithAccount()
                ->setWithFiles(),
        )->getItems()->first();
        if ( ! $payment) {
            abort(412);
        }

        if ($payment->getInvoiceId()) {
            $payment->setInvoice($this->invoiceService->getById($payment->getInvoiceId()));
        }

        return response()->json([
            'payment'      => new PaymentResource($payment),
            'transactions' => $this->makeAllocationRows($payment),
            'billing'      => $this->getPaymentHistoryCommand->execute($paymentId, lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)),
            'accounts'     => new AccountsSelectResource($this->accountService->getAllSorted(), false),
            'periods'      => new PeriodsSelectResource($this->periodService->getOpenPeriods()),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function save(DefaultRequest $request, ?int $invoiceId = null): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        $this->paymentGate->assertCanEdit($request->getIntOrNull('id'));

        $payment = $this->linkPaymentCommand->execute(
            $request->getIntOrNull('id'),
            $request->getStringOrNull('name'),
            BillingDecimal::input($request->input('cost'), 'cost'),
            $request->getStringOrNull('comment'),
            $request->getIntOrNull('account_id'),
            $request->getBool('verified'),
            $request->getStringOrNull('paidAt'),
            lc::user()->getId(),
        );

        if ($payment === null) {
            abort(404);
        }

        if ($request->allFiles()) {
            $this->fileService->storePaymentFiles($request->allFiles(), $payment->getId());
        }

        if ($payment->getAccountId()) {
            $this->recalcClaimsPaidCommand->executeForAccount($payment->getAccountId());
        }

        return response()->json([
            'payment' => new PaymentResource($payment),
        ]);
    }

    public function delete(int $id): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_DROP)) {
            abort(403);
        }

        return response()->json($this->deletePaymentCommand->execute($id));
    }

    public function canPayAll(int $invoiceId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        $invoice = $this->invoiceService->search(
            new InvoiceSearcher()->setId($invoiceId)->setWithClaims(),
        )->getItems()->first();

        if ( ! $invoice) {
            abort(412, 'Счёт не найден');
        }

        $accountId = $invoice->getAccountId();
        $balance   = $this->balanceService->getBalance($accountId);

        $totalClaimsCost = 0;
        $claims          = $invoice->getClaims() ? : [];
        foreach ($claims as $claim) {
            $claimCost = Kopecks::from($claim->getPayable()) - Kopecks::from($claim->getPaid() ?? 0);
            if ($claimCost > 0) {
                $totalClaimsCost += $claimCost;
            }
        }

        return response()->json([
            'invoiceId'     => $invoiceId,
            'totalClaims'   => Kopecks::rubles($totalClaimsCost),
            'totalPayments' => $balance,
            'canCover'      => Kopecks::from($balance) >= $totalClaimsCost,
            'willPay'       => min($balance, Kopecks::rubles($totalClaimsCost)),
            'totalClaimsCents' => $totalClaimsCost,
            'balanceCents'  => Kopecks::from((float) $balance),
            'willPayCents'  => min(Kopecks::from((float) $balance), $totalClaimsCost),
        ]);
    }

    public function payAll(DefaultRequest $request, int $invoiceId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        $invoice = $this->fetchInvoice($invoiceId);
        if ($invoice?->getPeriodId()) {
            $this->periodGate->assertNotClosed($invoice->getPeriodId());
        }

        if ($invoice?->getAccountId()) {
            $this->allocateAllCommand->execute(
                $invoice->getAccountId(),
                lc::user()->getId(),
                $invoiceId,
                $request->getIntOrNull('expectedBalance'),
                $request->getIntOrNull('expectedClaims'),
            );
        }

        return response()->json(true);
    }

    public function payClaim(DefaultRequest $request): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        $this->allocateCommand->execute(
            $request->getInt('claim_id'),
            BillingDecimal::input($request->input('cost'), 'cost'),
            lc::user()->getId(),
            null,
            $request->getStringOrNull('idempotencyKey'),
        );

        return response()->json(true);
    }

    public function unallocatedTransactions(int $accountId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        $payments  = $this->paymentService->getVerifiedByAccount($accountId);
        $allocated = $this->allocationRepository->getActiveAllocatedSumsByPaymentIds($payments->getIds());

        $rows = [];
        foreach ($payments as $payment) {
            $free = round((float) $payment->getNetCost() - ($allocated[$payment->getId()] ?? 0.0), 2);
            if ($free > 0) {
                $rows[] = new PaymentFreeAmountResource($payment, $free);
            }
        }

        return response()->json(['transactions' => $rows]);
    }

    public function accountBalance(int $accountId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }

        $balance = $this->balanceService->getBalance($accountId);

        return response()->json([
            'balance' => $balance,
        ]);
    }

    public function getInvoices(int $accountId, int $periodId): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_VIEW)) {
            abort(403);
        }
        if ( ! $this->accountService->getById($accountId) || ! $this->periodService->getById($periodId)) {
            abort(412);
        }

        $searcher = new InvoiceSearcher()
            ->setAccountId($accountId)
            ->setPeriodId($periodId)
            ->setWithPeriod()
            ->setSortOrderProperty(Invoice::ID, SearcherInterface::SORT_ORDER_DESC)
        ;

        $invoices = $this->invoiceService->search($searcher);

        return response()->json([
            'invoices' => new InvoicesSelectResource($invoices->getItems()),
        ]);
    }

    public function odataExport(DefaultRequest $request, ?int $paymentId = null): JsonResponse
    {
        if ( ! lc::roleDecorator()->can(PermissionEnum::PAYMENTS_EDIT)) {
            abort(403);
        }

        return response()->json(['success' => false, 'message' => 'Старый экспорт в 1С отключён после перехода на распределения'], 409);
    }

    /**
     * Куда ушёл платёж: действующие списания и свободный остаток («аванс»), если он есть.
     */
    private function makeAllocationRows(PaymentEntity $payment): array
    {
        $allocations = $this->allocationRepository->getActiveByPaymentId($payment->getId());

        $claimIds = [];
        foreach ($allocations as $allocation) {
            if ($allocation->getClaimId() !== null) {
                $claimIds[] = $allocation->getClaimId();
            }
        }

        $invoiceIdByClaim = [];
        if ($claimIds !== []) {
            foreach ($this->claimService->search(new ClaimSearcher()->setIds($claimIds))->getItems() as $claim) {
                $invoiceIdByClaim[$claim->getId()] = $claim->getInvoiceId();
            }
        }

        $rows      = [];
        $allocated = 0.0;
        foreach ($allocations as $allocation) {
            $allocated += (float) $allocation->getAmount();
            $rows[]    = new AllocationResource($allocation, $invoiceIdByClaim[$allocation->getClaimId()] ?? null);
        }

        $free = round((float) $payment->getNetCost() - $allocated, 2);
        if ($payment->isVerified() && $free > 0) {
            $rows[] = new PaymentFreeAmountResource($payment, $free);
        }

        return $rows;
    }

    private function fetchInvoice(int $invoiceId): ?InvoiceEntity
    {
        $invoice = $this->invoiceService->getById($invoiceId);
        $period  = $invoice ? $this->periodService->getById($invoice->getPeriodId()) : null;
        $invoice?->setPeriod($period);

        return $invoice;
    }
}
