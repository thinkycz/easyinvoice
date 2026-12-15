export function blankSupplier() {
    return {
        legal_name: '',
        register_entry: '',
        document_language: 'cs',
        bic: '',
        display_name: '',
        registration_number: '',
        vat_number: '',
        is_vat_payer: false,
        street: '',
        city: '',
        postal_code: '',
        email: '',
        phone: '',
        bank_account: '',
        bank_code: '',
        default_due_days: 14,
    };
}
export function blankCustomer() {
    return {
        name: '',
        registration_number: '',
        vat_number: '',
        street: '',
        city: '',
        postal_code: '',
        email: '',
        phone: '',
        payment_due_days: null as number | null,
        notes: '',
    };
}
