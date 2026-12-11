<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\MyBankApi;
use Illuminate\Http\Request;

class LoansController extends Controller
{
    public function index(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        // 1 sola petición HTTP: cada préstamo ya incluye client_name y client_number
        $res = $api->listLoans($accessToken, 0, 1000);
        $error = null;
        $loans = [];

        if (!$res['ok']) {
            $error = $api->errorMessage($res, 'No se pudieron cargar los préstamos.');
        } else {
            $loans = is_array($res['data']) ? $res['data'] : [];
        }

        return view('auth.loans.index', [
            'loans'      => $loans,
            'clientsMap' => [],
            'error'      => $error,
        ]);
    }

    public function create(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        // 1 sola consulta ligera para el buscador predictivo
        $clientsRes = $api->clientsLookup($accessToken);
        $clients = ($clientsRes['ok'] && is_array($clientsRes['data'])) ? $clientsRes['data'] : [];

        return view('auth.loans.create', [
            'clients'          => $clients,
            'selectedClientId' => $request->query('client_id'),
        ]);
    }

    public function store(Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate([
            'client_id'               => ['required', 'integer', 'min:1'],
            'principal_amount'        => ['required', 'numeric', 'min:1'],
            'interest_rate'           => ['required', 'numeric', 'min:3.50', 'max:7.50'],
            'payment_amount_override' => ['nullable', 'numeric', 'min:0'],
            'payments_count'          => ['required', 'integer', 'min:1', 'max:104'],
            'frequency'               => ['required', 'in:WEEKLY,BIWEEKLY,MONTHLY,YEARLY'],
            'start_date'              => ['required', 'date'],
        ], [
            'client_id.required'        => 'Selecciona un cliente registrado.',
            'principal_amount.required' => 'El capital prestado es obligatorio.',
            'principal_amount.min'      => 'El capital debe ser mayor a $0.',
            'interest_rate.required'    => 'La tasa de interés es obligatoria.',
            'interest_rate.min'         => 'La tasa mínima es 3.50%.',
            'interest_rate.max'         => 'La tasa máxima es 7.50%.',
            'payments_count.required'   => 'El número de pagos es obligatorio.',
            'payments_count.min'        => 'Ingresa un número de pagos válido para la frecuencia elegida.',
            'frequency.required'        => 'La frecuencia de pago es obligatoria.',
            'start_date.required'       => 'La fecha de entrega del dinero es obligatoria.',
        ]);

        $payload = [
            'client_id'        => (int) $data['client_id'],
            'principal_amount' => (float) $data['principal_amount'],
            'interest_rate'    => (float) $data['interest_rate'],
            'payments_count'   => (int) $data['payments_count'],
            'frequency'        => $data['frequency'],
            'start_date'       => $data['start_date'],
        ];

        if (!empty($data['payment_amount_override']) && (float) $data['payment_amount_override'] > 0) {
            $payload['payment_amount_override'] = (float) $data['payment_amount_override'];
        }

        $res = $api->createLoan($accessToken, $payload);

        if (!$res['ok']) {
            $msg = $api->errorMessage($res, 'Verifica los datos ingresados.');
            return back()->withInput()->withErrors([
                'loan_create' => "No se pudo crear el préstamo: {$msg}",
            ]);
        }

        $loanId = $res['data']['id'] ?? null;
        $clientId = $res['data']['client_id'] ?? null;
        $amount = $payload['principal_amount'] ?? 0;

        AuditLog::record(
            'loans',
            'create',
            'Abrió préstamo de $' . number_format($amount, 2) . " (cliente ID #{$clientId})",
            ['loan_id' => $loanId, 'payload' => $payload],
            $loanId,
            'loan'
        );

        return redirect()
            ->route('loans.show', ['loanId' => $loanId])
            ->with('success', 'Préstamo creado correctamente con calendario de pagos.');
    }

    public function show(int $loanId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        // 1 sola petición HTTP consolidada en lugar de 5 llamadas secuenciales
        $fullRes = $api->getLoanFull($accessToken, $loanId);
        if (!$fullRes['ok']) {
            return redirect()->route('loans.index')
                ->withErrors(['loan' => $api->errorMessage($fullRes, 'Préstamo no encontrado.')]);
        }

        $bundle = $fullRes['data'];

        return view('auth.loans.show', [
            'loan'       => $bundle['loan'] ?? [],
            'summary'    => $bundle['summary'] ?? null,
            'payments'   => is_array($bundle['payments'] ?? null) ? $bundle['payments'] : [],
            'client'     => $bundle['client'] ?? null,
            'surcharges' => is_array($bundle['surcharges'] ?? null) ? $bundle['surcharges'] : [],
            'error'      => null,
        ]);
    }

    public function paySurcharge(int $loanId, int $surchargeId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $res = $api->paySurcharge($accessToken, $loanId, $surchargeId);

        if (!$res['ok']) {
            $msg = $api->errorMessage($res, 'Intenta nuevamente.');
            return back()->withErrors(['surcharge_pay' => "No se pudo liquidar el recargo: {$msg}"]);
        }

        AuditLog::record(
            'payments',
            'pay_surcharge',
            "Liquidó recargo ID #{$surchargeId} del préstamo ID #{$loanId}",
            ['loan_id' => $loanId, 'surcharge_id' => $surchargeId],
            $loanId,
            'loan'
        );

        return redirect()
            ->route('loans.show', ['loanId' => $loanId])
            ->with('success', 'Recargo liquidado correctamente. El préstamo principal no fue modificado.');
    }

    public function storeSurcharge(int $loanId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.required' => 'El monto del recargo es obligatorio.',
            'amount.min'      => 'El monto debe ser mayor a $0.',
        ]);

        $res = $api->createSurcharge(
            $accessToken,
            $loanId,
            (float) $data['amount'],
            $data['reason'] ?? null
        );

        if (!$res['ok']) {
            $msg = $api->errorMessage($res, 'Intenta nuevamente.');
            return back()->withErrors(['surcharge' => "No se pudo autorizar el recargo: {$msg}"]);
        }

        AuditLog::record(
            'loans',
            'surcharge',
            'Autorizó recargo de $' . number_format((float) $data['amount'], 2) . " en préstamo ID #{$loanId}",
            ['loan_id' => $loanId, 'amount' => (float) $data['amount'], 'reason' => $data['reason'] ?? null],
            $loanId,
            'loan'
        );

        return redirect()
            ->route('loans.show', ['loanId' => $loanId])
            ->with('success', 'Recargo por mora autorizado correctamente.');
    }

    public function pay(int $loanId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login')->withErrors(['login' => 'Sesión inválida.']);
        }

        $data = $request->validate([
            'amount_paid'    => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'in:CASH,TRANSFER,CARD,OTHER'],
            'schedule_id'    => ['nullable', 'integer', 'min:1'],
            'notes'          => ['nullable', 'string', 'max:255'],
        ], [
            'amount_paid.required'    => 'El monto del pago es obligatorio.',
            'amount_paid.min'         => 'El monto debe ser mayor a $0.',
            'payment_method.required' => 'El método de pago es obligatorio.',
        ]);

        $payload = [
            'loan_id'        => $loanId,
            'amount_paid'    => (float) $data['amount_paid'],
            'payment_method' => $data['payment_method'],
            'schedule_id'    => !empty($data['schedule_id']) ? (int) $data['schedule_id'] : null,
            'notes'          => $data['notes'] ?? null,
        ];

        $res = $api->createPayment($accessToken, $payload);

        if (!$res['ok']) {
            $msg = $api->errorMessage($res, 'Verifica el monto ingresado.');
            return back()->withErrors(['payment' => "No se pudo registrar el pago: {$msg}"]);
        }

        $paymentData = $res['data'];
        $ticketNumber = $paymentData['ticket']['ticket_number'] ?? '—';
        $paymentIdCreated = $paymentData['payment']['id'] ?? null;
        $paidAtRaw = $paymentData['payment']['paid_at'] ?? null;

        // 1 sola llamada consolidada para datos del ticket imprimible
        $fullRes = $api->getLoanFull($accessToken, $loanId);
        $bundle = $fullRes['ok'] ? $fullRes['data'] : [];
        $loan = $bundle['loan'] ?? [];
        $summary = $bundle['summary'] ?? [];
        $cl = $bundle['client'] ?? [];
        $paymentsCount = is_array($bundle['payments'] ?? null) ? count($bundle['payments']) : 1;

        session()->flash('ticket_data', [
            'ticket_number'  => $ticketNumber,
            'payment_id'     => $paymentIdCreated,
            'loan_id'        => $loanId,
            'client_name'    => $cl['full_name'] ?? '—',
            'client_number'  => $cl['client_number'] ?? '—',
            'client_phone'   => $cl['phone'] ?? '',
            'amount_paid'    => (float) $data['amount_paid'],
            'payment_method' => $data['payment_method'],
            'payment_number' => $paymentsCount,
            'payments_total' => $loan['payments_count'] ?? '—',
            'total_amount'   => $loan['total_amount'] ?? 0,
            'remaining'      => $summary['remaining_balance'] ?? 0,
            'paid_at_iso'    => $paidAtRaw,
            'paid_at'        => now()->setTimezone(config('app.timezone'))->format('d/m/Y H:i'),
            'notes'          => $data['notes'] ?? null,
        ]);

        AuditLog::record(
            'payments',
            'pay',
            'Registró pago de $' . number_format((float) $data['amount_paid'], 2) . " al préstamo ID #{$loanId} (ticket {$ticketNumber})",
            ['loan_id' => $loanId, 'amount_paid' => (float) $data['amount_paid'], 'method' => $data['payment_method'], 'ticket' => $ticketNumber],
            $loanId,
            'loan'
        );

        return redirect()
            ->route('loans.show', ['loanId' => $loanId])
            ->with('payment_ok', "Pago registrado. Ticket: {$ticketNumber}");
    }

    public function ticket(int $loanId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login');
        }

        // Si no se pide un payment_id específico y acaba de pagar, usar el flash directamente (0 llamadas API)
        $requestedPaymentId = $request->query('payment_id');
        if (!$requestedPaymentId) {
            $flashData = session('ticket_data');
            if (is_array($flashData) && (int) ($flashData['loan_id'] ?? 0) === $loanId) {
                return view('auth.loans.ticket', ['ticket' => $flashData]);
            }
        }

        // 1 sola llamada consolidada para reimprimir cualquier ticket histórico
        $fullRes = $api->getLoanFull($accessToken, $loanId);
        if (!$fullRes['ok']) {
            return redirect()->route('loans.index')
                ->withErrors(['loan' => $api->errorMessage($fullRes, 'No se pudo cargar el comprobante.')]);
        }

        $bundle = $fullRes['data'];
        $loan = $bundle['loan'] ?? [];
        $summary = $bundle['summary'] ?? [];
        $cl = $bundle['client'] ?? [];
        $allPayments = is_array($bundle['payments'] ?? null) ? $bundle['payments'] : [];

        $totalPayments = count($allPayments);
        $targetPayment = null;

        if ($requestedPaymentId) {
            foreach ($allPayments as $p) {
                if ((string) ($p['id'] ?? '') === (string) $requestedPaymentId) {
                    $targetPayment = $p;
                    break;
                }
            }
        }

        if (!$targetPayment) {
            $targetPayment = $totalPayments > 0 ? $allPayments[0] : null;
        }

        if (!$targetPayment) {
            return redirect()->route('loans.show', ['loanId' => $loanId])
                ->withErrors(['ticket' => 'Este préstamo aún no tiene pagos registrados para imprimir.']);
        }

        $rawPaidAt = $targetPayment['paid_at'] ?? null;
        $paidAtIso = null;
        $paidAtFormatted = now()->setTimezone(config('app.timezone'))->format('d/m/Y H:i');

        if ($rawPaidAt) {
            $parsedUtc = \Carbon\Carbon::parse($rawPaidAt, 'UTC');
            $paidAtIso = $parsedUtc->toIso8601String();
            $paidAtFormatted = $parsedUtc->setTimezone(config('app.timezone'))->format('d/m/Y H:i');
        }

        $ticketData = [
            'ticket_number'  => $targetPayment['ticket_number'] ?? '—',
            'payment_id'     => $targetPayment['id'] ?? null,
            'loan_id'        => $loanId,
            'client_name'    => $cl['full_name'] ?? '—',
            'client_number'  => $cl['client_number'] ?? '—',
            'client_phone'   => $cl['phone'] ?? '',
            'amount_paid'    => (float) ($targetPayment['amount_paid'] ?? 0),
            'payment_method' => $targetPayment['payment_method'] ?? 'CASH',
            'payment_number' => $targetPayment['payment_number'] ?? $totalPayments,
            'payments_total' => $loan['payments_count'] ?? '—',
            'total_amount'   => $loan['total_amount'] ?? 0,
            'remaining'      => $summary['remaining_balance'] ?? 0,
            'paid_at_iso'    => $paidAtIso,
            'paid_at'        => $paidAtFormatted,
            'notes'          => $targetPayment['notes'] ?? null,
        ];

        return view('auth.loans.ticket', ['ticket' => $ticketData]);
    }

    public function ticketPdf(int $loanId, Request $request, MyBankApi $api)
    {
        $accessToken = session('mybank_access_token');
        if (!$accessToken) {
            return redirect()->route('login');
        }

        $ticketNumber = trim((string) $request->query('ticket_number', ''));
        $requestedPaymentId = $request->query('payment_id');

        if ($ticketNumber === '' || $ticketNumber === '—') {
            $fullRes = $api->getLoanFull($accessToken, $loanId);
            if (!$fullRes['ok']) {
                return redirect()->route('loans.show', ['loanId' => $loanId])
                    ->withErrors(['ticket' => $api->errorMessage($fullRes, 'No se pudo localizar el comprobante.')]);
            }
            $allPayments = is_array($fullRes['data']['payments'] ?? null) ? $fullRes['data']['payments'] : [];
            $targetPayment = null;
            if ($requestedPaymentId) {
                foreach ($allPayments as $p) {
                    if ((string) ($p['id'] ?? '') === (string) $requestedPaymentId) {
                        $targetPayment = $p;
                        break;
                    }
                }
            }
            if (!$targetPayment && count($allPayments) > 0) {
                $targetPayment = $allPayments[0];
            }
            $ticketNumber = (string) ($targetPayment['ticket_number'] ?? '');
        }

        if ($ticketNumber === '' || !preg_match('/^[A-Z]{3}-\d{8}-\d{6}$/', strtoupper($ticketNumber))) {
            return redirect()->route('loans.show', ['loanId' => $loanId])
                ->withErrors(['ticket' => 'Este pago no cuenta con un folio PDF válido.']);
        }

        $cleanFolio = strtoupper($ticketNumber);
        $pdfRes = $api->downloadTicketPdf($accessToken, $cleanFolio, true);
        if (!$pdfRes['ok']) {
            return redirect()->route('loans.show', ['loanId' => $loanId])
                ->withErrors(['ticket' => $api->errorMessage($pdfRes, 'No se pudo generar el PDF del ticket.')]);
        }

        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';
        $fileName = "Comprobante-{$cleanFolio}.pdf";

        return response($pdfRes['content'], 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$fileName}\"",
            'Cache-Control'       => 'private, no-store, max-age=0',
        ]);
    }
}
