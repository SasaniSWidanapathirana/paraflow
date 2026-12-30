<?php
/**
 * Fields on each request form, as shown on the Administrator's "Form Fields" settings.
 * locked = the workflow engine or a rule depends on it, so it is always required.
 */
const FORM_FIELDS = [
    TYPE_MEDICAL => [
        ['key' => 'employee',       'label' => 'Employee identification', 'input' => 'From the signed-in account', 'required' => true,  'locked' => true,  'note' => 'Identifies the claimant and their department'],
        ['key' => 'title',          'label' => 'Claim title',             'input' => 'Text',                       'required' => true,  'locked' => true,  'note' => 'Shown in lists and queues'],
        ['key' => 'treatment_date', 'label' => 'Treatment date',          'input' => 'Date',                       'required' => true,  'locked' => true,  'note' => 'Used for the claim-age eligibility rule'],
        ['key' => 'amount',         'label' => 'Claim amount (LKR)',      'input' => 'Amount',                     'required' => true,  'locked' => true,  'note' => 'Checked against the yearly limit'],
        ['key' => 'description',    'label' => 'Brief description',       'input' => 'Long text',                  'required' => true,  'locked' => false, 'note' => ''],
        ['key' => 'receipt',        'label' => 'Bill / receipt',          'input' => 'File (PDF or image)',        'required' => true,  'locked' => false, 'note' => 'Sensitive: visible to HR and Finance only'],
    ],
    TYPE_PURCHASE => [
        ['key' => 'title',          'label' => 'Request title',           'input' => 'Text',                       'required' => true,  'locked' => true,  'note' => 'Shown in lists and queues'],
        ['key' => 'category',       'label' => 'Category',                'input' => 'Choice',                     'required' => true,  'locked' => true,  'note' => 'Decides the quotation rule'],
        ['key' => 'items',          'label' => 'Items (description, quantity, unit price)', 'input' => 'Item rows', 'required' => true, 'locked' => true, 'note' => 'Total is calculated from these and checked against the yearly budget by Finance'],
        ['key' => 'needed_by',      'label' => 'Needed-by date',          'input' => 'Date',                       'required' => true,  'locked' => false, 'note' => ''],
        ['key' => 'justification',  'label' => 'Business justification',  'input' => 'Long text',                  'required' => true,  'locked' => false, 'note' => 'Reviewed by the Head of Operations'],
        ['key' => 'quotation',      'label' => 'Supplier quotation',      'input' => 'File (PDF or image)',        'required' => false, 'locked' => false, 'note' => 'Required automatically above each category\'s quotation threshold'],
    ],
];
