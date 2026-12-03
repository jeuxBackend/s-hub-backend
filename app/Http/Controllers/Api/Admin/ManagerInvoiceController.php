<?php

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Invoice\AddManagerInvoiceAction;
use App\Actions\Invoice\ConfirmManagerInvoicePaymentAction;
use App\Actions\Invoice\DeleteInvoiceAction;
use App\Actions\Invoice\GetManagerInvoicesAction;
use App\Actions\Invoice\UpdateInvoiceAction;
use App\Http\Controllers\Controller;
use App\Models\ManagerInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

class ManagerInvoiceController extends Controller
{
    public function __construct(
        protected GetManagerInvoicesAction $getInvoicesAction,
        protected AddManagerInvoiceAction $createInvoiceAction,
        protected UpdateInvoiceAction $updateInvoiceAction,
        protected DeleteInvoiceAction $deleteInvoiceAction,
        protected ConfirmManagerInvoicePaymentAction $confirmPaymentAction,
    ) {
    }

    /**
     * Display a listing of manager invoices
     */
    public function index(Request $request)
    {
        $data = $request->all();
        $data['institution_ids'] = auth()->user()->assignedInstitutionIds();

        $invoices = $this->getInvoicesAction->handle($data);

        return $this->paginatedResponse(
            JsonResource::collection($invoices),
            'Invoices retrieved successfully'
        );
    }

    /**
     * Store a newly created invoice
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'manager_id' => 'required|exists:admins,id',
            'institution_id' => 'nullable|exists:institutions,id',
            'number_of_instutes' => 'required|integer|min:1',
            'price_per_instute' => 'required|numeric|min:0',
            'currency' => 'nullable|string|size:3',
            'due_date' => 'required|date|after:today',
            'status' => 'nullable|in:pending,pending_confirmation,paid,overdue',
        ]);

        // A scoped admin (e.g. country admin) can only invoice managers / schools in their scope.
        $ids = auth()->user()->assignedInstitutionIds();
        if ($ids !== null) {
            $managerSchools = \App\Models\Institution::where('manager_id', $data['manager_id']);
            $inScope = !empty($data['institution_id'])
                ? in_array((int) $data['institution_id'], $ids, true)
                : ((clone $managerSchools)->whereIn('id', $ids)->exists() && !(clone $managerSchools)->whereNotIn('id', $ids)->exists());

            if (!$inScope) {
                return $this->errorResponse('You do not manage this institution.', 403);
            }
        }

        $data['created_by'] = auth()->id();

        $invoice = $this->createInvoiceAction->handle($data);

        return $this->successResponse($invoice, 'Invoice created successfully', 201);
    }

    /**
     * Display the specified invoice
     */
    public function show(string $id)
    {
        $invoice = ManagerInvoice::with(['manager', 'creator', 'institution'])->findOrFail($id);

        $this->assertInvoiceInScope($invoice);

        return $this->successResponse($invoice);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $data = $request->validate([
            'number_of_instutes' => 'sometimes|integer|min:1',
            'price_per_instute' => 'sometimes|numeric|min:0',
            'currency' => 'sometimes|nullable|string|size:3',
            'due_date' => 'sometimes|date',
            'status' => 'sometimes|in:pending,pending_confirmation,paid,overdue',
        ]);

        $this->assertInvoiceInScope(ManagerInvoice::findOrFail($id));

        $invoice = $this->updateInvoiceAction->handle($data, $id);

        return $this->successResponse($invoice, 'Invoice updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->assertInvoiceInScope(ManagerInvoice::findOrFail($id));

        $this->deleteInvoiceAction->handle($id);

        return $this->successResponse(null, 'Invoice deleted successfully');
    }

    /**
     * Confirm a manager's submitted payment, marking the invoice paid.
     */
    public function confirm(string $id)
    {
        $this->assertInvoiceInScope(ManagerInvoice::findOrFail($id));

        try {
            $invoice = $this->confirmPaymentAction->handle($id, auth()->id());
            return $this->successResponse(
                $invoice->load(['manager', 'creator', 'institution', 'confirmedBy']),
                'Payment confirmed, invoice marked as paid'
            );
        } catch (ValidationException $e) {
            return $this->errorResponse(collect($e->errors())->flatten()->first(), 422);
        }
    }

    /**
     * 404 when the invoice belongs to a manager / school outside the caller's scope.
     */
    private function assertInvoiceInScope(ManagerInvoice $invoice): void
    {
        if (!$invoice->isInScope(auth()->user()->assignedInstitutionIds())) {
            abort(404);
        }
    }
}
