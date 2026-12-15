export interface AuthUser {
    id: number;
    email: string;
    locale: string;
    email_verified_at: string | null;
    active_company_id: number | null;
}

export interface Company {
    id: number;
    legal_name: string;
    register_entry: string | null;
    document_language: string;
    bic: string | null;
    display_name: string | null;
    registration_number: string | null;
    vat_number: string | null;
    is_vat_payer: boolean;
    street: string;
    city: string;
    postal_code: string;
    country_code: string;
    email: string;
    phone: string | null;
    bank_account: string;
    bank_code: string;
    default_due_days: number;
}

export interface Client {
    id: number;
    name: string;
    registration_number: string | null;
    vat_number: string | null;
    street: string;
    city: string;
    postal_code: string;
    country_code: string;
    email: string | null;
    phone: string | null;
    payment_due_days: number | null;
    notes: string | null;
    archived_at: string | null;
}

export interface Project {
    id: number;
    client_id: number;
    client_name: string;
    name: string;
    project_number: string | null;
    contract_number: string | null;
    hourly_rate: string | null;
    payment_due_days: number | null;
    status: 'active' | 'paused' | 'closed';
    notes: string | null;
}

export interface InvoiceItem {
    id?: number;
    corrected_invoice_item_id?: number | null;
    description: string;
    quantity: string;
    unit: string;
    unit_price_without_vat: string;
    vat_rate: string;
    total_without_vat?: string;
    total_vat?: string;
    total_with_vat?: string;
}

export type InvoicePaymentSource = 'manual' | 'mark_paid';
export type InvoicePaymentState = 'unpaid' | 'partial' | 'settled' | 'overpaid';

export interface InvoicePaymentSummary {
    original_amount: string;
    credited_amount: string;
    adjusted_amount: string;
    advance_applied_amount: string;
    amount_paid: string;
    amount_refunded: string;
    net_paid: string;
    amount_covered: string;
    amount_due: string;
    overpaid_amount: string;
    state: InvoicePaymentState;
    can_undo_mark_paid: boolean;
}

export interface InvoicePayment {
    id: number;
    amount: string;
    paid_on: string;
    source: InvoicePaymentSource;
    variable_symbol: string | null;
    reference: string | null;
    note: string | null;
    reversed_at: string | null;
    reversal_reason: string | null;
    allocated: boolean;
    recorded_by: string;
    reversed_by: string | null;
    refundable_amount: string;
    refunds: InvoicePaymentRefund[];
}

export type InvoiceAdvanceTaxCorrectionCause =
    'payment_reversal' | 'refund' | 'refund_reversal';

export interface InvoiceRefundTaxCorrection {
    id: number;
    cause: InvoiceAdvanceTaxCorrectionCause;
    document_id: number;
    document_number: string | null;
}

export interface InvoicePaymentRefund {
    id: number;
    amount: string;
    refunded_on: string;
    reason: string;
    reference: string | null;
    note: string | null;
    reversed_at: string | null;
    reversal_reason: string | null;
    recorded_by: string;
    reversed_by: string | null;
    corrections: InvoiceRefundTaxCorrection[];
}

export interface Invoice {
    payment_qr?: string | null;
    id: number;
    client_id: number;
    client_name: string;
    project_id: number | null;
    project_name: string | null;
    number: string | null;
    variable_symbol: string | null;
    issue_date: string;
    tax_date: string | null;
    due_date: string | null;
    currency: 'CZK' | 'EUR' | 'USD' | 'GBP';
    exchange_rate?: string | null;
    rate_date?: string | null;
    rate_source?: string | null;
    notes: string | null;
    total_without_vat: string;
    total_vat: string;
    total_with_vat: string;
    status: 'draft' | 'issued' | 'paid' | 'cancelled';
    document_type:
        | 'invoice'
        | 'credit_note'
        | 'proforma'
        | 'advance_tax_document'
        | 'advance_tax_correction';
    source_proforma_id: number | null;
    source_proforma_number: string | null;
    final_invoice_id: number | null;
    final_invoice_number: string | null;
    final_invoice_status: 'draft' | 'issued' | 'paid' | 'cancelled' | null;
    advance_applied_amount: string;
    corrected_invoice_id: number | null;
    corrected_invoice_number: string | null;
    correction_reason: string | null;
    correction_date: string | null;
    issued_at: string | null;
    paid_at: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    can_cancel: boolean;
    overdue: boolean;
    payment_summary: InvoicePaymentSummary | null;
    items?: InvoiceItem[];
    payments?: InvoicePayment[];
    credit_notes?: InvoiceCreditNoteLink[];
    advance_allocations?: InvoiceAdvanceAllocation[];
    advance_tax_lines?: InvoiceAdvanceTaxLine[];
    vat_settlement_lines?: InvoiceVatSettlementLine[];
    advance_tax_source?: AdvanceTaxSource | null;
    advance_tax_documents?: AdvanceTaxSource[];
}

export interface InvoiceAdvanceTaxLine {
    vat_rate: string;
    base_amount: string;
    vat_amount: string;
    gross_amount: string;
}

export interface InvoiceVatSettlementLine {
    vat_rate: string;
    supply_base_amount: string;
    supply_vat_amount: string;
    supply_gross_amount: string;
    advance_base_amount: string;
    advance_vat_amount: string;
    advance_gross_amount: string;
    difference_base_amount: string;
    difference_vat_amount: string;
    difference_gross_amount: string;
}

export interface AdvanceTaxSource {
    proforma_id: number;
    proforma_number: string | null;
    payment_id: number;
    paid_on: string;
    original_document_id: number;
    original_document_number: string | null;
    correction_document_id: number | null;
    correction_document_number: string | null;
    current_correction_cause: InvoiceAdvanceTaxCorrectionCause | null;
    current_refund_id: number | null;
    current_refund_reason: string | null;
    current_refund_reference: string | null;
    current_refund_reversal_reason: string | null;
    current_corrects_document_id: number | null;
    current_corrects_document_number: string | null;
    corrections: AdvanceTaxCorrectionLink[];
}

export interface AdvanceTaxCorrectionLink {
    id: number;
    cause: InvoiceAdvanceTaxCorrectionCause;
    refund_id: number | null;
    corrects_document_id: number;
    correction_document_id: number;
    correction_document_number: string | null;
}

export interface AdvanceTaxComplianceItem {
    proforma_id: number;
    proforma_number: string | null;
    payment_id: number;
    amount: string;
    paid_on: string;
    reversed_at: string | null;
    state: 'eligible' | 'manual_review';
    reason: string | null;
}

export interface AdvanceTaxDeliveryIssue {
    invoice_id: number;
    number: string | null;
    document_type: 'advance_tax_document' | 'advance_tax_correction';
    state: 'missing_recipient' | 'delivery_failed' | 'not_sent';
}

export interface AdvanceTaxRefundIssue {
    proforma_id: number;
    proforma_number: string | null;
    payment_id: number;
    refund_id: number;
    amount: string;
    refunded_on: string;
    state: 'missing_refund_correction' | 'missing_refund_reversal_correction';
}

export interface InvoiceAdvanceAllocation {
    id: number;
    amount: string;
    proforma_id: number;
    payment_id: number;
    paid_on: string;
}

export interface InvoiceCreditNoteLink {
    id: number;
    number: string | null;
    status: 'draft' | 'issued';
    issue_date: string;
    total_with_vat: string;
}

export type InvoiceEmailStatus = 'queued' | 'sent' | 'failed' | 'cancelled';

export interface InvoiceEmailDefaults {
    recipient: string;
    subject: string;
    body: string;
}

export interface InvoiceEmailDelivery {
    id: number;
    recipient: string;
    subject: string;
    status: InvoiceEmailStatus;
    queued_at: string;
    sent_at: string | null;
    failed_at: string | null;
    cancelled_at: string | null;
    failure_summary: string | null;
    sent_by: string;
}

export interface Pagination<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface AppMeta {
    name: string;
    locale: string;
    locales: string[];
    assistant_enabled: boolean;
}

export interface FlashProps {
    success: string | null;
    error: string | null;
}

export interface ConversationItem {
    id: string;
    title: string;
    updated_at: string;
}

/**
 * A single chat message as serialized by `ConversationRepository`.
 *
 * `role` is intentionally a string (not a narrow union) because the
 * AI SDK may emit values such as `system` or `tool` that the frontend
 * does not branch on. `content` is nullable because persisted rows
 * may carry a `null` content (e.g. tool-call placeholders).
 */
export interface ChatMessage {
    role: string;
    content: string | null;
}

/**
 * The conversation payload rendered on the dashboard.
 */
export interface ChatConversation {
    id: string;
    title: string;
    messages: ChatMessage[];
}

/**
 * A multiple-choice clarification produced by the
 * AskClarifyingQuestionsTool. `recommended_option` is the option text
 * the agent recommends (not its index) and may be null when the agent
 * does not express a preference.
 */
export interface AgentClarification {
    question: string;
    options: string[];
    recommended_option: string | null;
}

/**
 * A snapshot of a background agent run, as serialized by
 * `AgentRunService::serializeActiveRun()` and shared with the dashboard
 * via Inertia. `last_event_id` lets the bridge resume polling without
 * replaying events the client has already seen.
 */
export interface AgentRunSnapshot {
    id: string;
    conversation_id: string;
    status: 'queued' | 'running' | 'completed' | 'failed' | 'cancelled';
    assistant_content: string;
    last_event_id: number | null;
    error: string | null;
}

export interface SharedProps {
    guest_until: string | null;
    [key: string]: unknown;

    app: AppMeta;
    auth: {
        user: AuthUser | null;
    };
    active_company: Company | null;
    company_onboarding_required: boolean;
    conversations: ConversationItem[];
    flash: FlashProps;
    errors: Record<string, string>;
}
