<?php

namespace App\Services;

use App\Models\DepartmentForm;

class LabInventoryCatalogService
{
    /**
     * Default inventory categories (editable in Laboratory Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_CATEGORIES = [
        'Hematology',
        'Clinical Chemistry',
        'Microbiology',
        'Hormones',
        'Serology',
        'Consumable',
    ];

    /**
     * Default laboratory brands (editable in Laboratory Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_BRANDS = [
        'Mindray',
        'Getein',
        'Finecare',
        'Topcheck',
        'Spinreact',
        'Sysmex',
        'BD Vacutainer',
        'Biolabo',
        'Human Diagnostics',
        'Roche',
    ];

    /**
     * Default laboratory suppliers (editable in Laboratory Settings).
     *
     * @var array<int, string>
     */
    public const DEFAULT_SUPPLIERS = [
        'Somali Medical Supplies Co.',
        'Horn of Africa Diagnostic Distributors',
        'Banadir Scientific & Healthcare Ltd.',
        'Global Health Reagents Mogadishu',
    ];

    /**
     * Default laboratory measurement units for reagents & consumables.
     *
     * @var array<int, string>
     */
    public const DEFAULT_UNITS = [
        'Kit',
        'Box',
        'Vial',
        'Bottle',
        'Container',
        'Pack',
        'Strip',
        'Test',
        'Piece',
    ];

    /**
     * Default laboratory analyzers and core instruments (including Centrifuge).
     *
     * @var array<int, string>
     */
    public const DEFAULT_ANALYZERS = [
        'Mindray BA 88A',
        'Mindray BC5000 CBC Analyzer',
        '107 Microscope',
        'Getein 1160 Hormones Analyzer',
        'Finecare Plus Hormones Analyzer',
        'Serology Rotation Mixer',
        'Coagulometer',
        'Mindray BS-240',
        'Sysmex XP-300',
        'ISE Electrolyte Pro',
        'Centrifuge',
        'Microhematocrit Centrifuge',
        'Incubator',
        'Water Bath',
    ];

    /**
     * Default incomplete / pending test statuses.
     *
     * @var array<int, string>
     */
    public const DEFAULT_INCOMPLETE_STATUSES = [
        'In Progress',
        'In Incubation',
        'Awaiting Redraw',
        'Pending Dilution',
        'Referred to Partner',
        'Doctor Clarification',
        'Pending Reagent / Calibration',
        'Pending Equipment Maintenance',
        'Pending Centrifuge Spin',
        'Awaiting Sample Recollection',
        'Under Senior Technologist Review',
        'On Hold — Hemolyzed Specimen',
        'On Hold — QNS (Insufficient Volume)',
        'Pending Repeat / Confirmation',
        'Resolved / Completed',
        'Cancelled by Ordering Physician',
    ];

    /**
     * Default actions required for incomplete / pending tests.
     *
     * @var array<int, string>
     */
    public const DEFAULT_ACTION_REQUIRED_OPTIONS = [
        'Call ward nurse for specimen redraw',
        'Dilute 1:5 with saline and re-run on analyzer',
        'Dilute 1:10 with saline and re-run on analyzer',
        'Read culture plate at next interval',
        'Dispatch specimen to referral partner lab',
        'Prioritize on immediate next batch run',
        'Doctor contacted for urgent clinical confirmation',
        'Re-spin sample in Centrifuge and separate serum/plasma',
        'Run fresh QC control and recalibrate analyzer',
        'Repeat test manually / confirmatory microscopy',
        'Contact reception / patient for fresh sample collection',
        'Switch to backup analyzer & release result',
        'Handover directly to incoming shift technologist',
        'Hold release pending senior technologist review',
    ];

    /**
     * Default specimen delay reasons.
     *
     * @var array<int, string>
     */
    public const DEFAULT_DELAY_REASONS = [
        'Reagent lot calibration in progress',
        'Hemolyzed sample requiring recollection',
        'Lipemic / clotted sample recollection',
        'Specimen dilution required due to high concentration',
        'Incubation in progress',
        'Routine maintenance / wash cycle in progress',
        'Confirmatory manual microscopy required',
        'Awaiting referral partner run',
        'Awaiting clinical doctor clarification',
        'Centrifuge processing / re-spin required',
        'Analyzer maintenance / downtime',
        'Awaiting reagent delivery from store',
    ];

    /**
     * Default equipment malfunctions / error messages.
     *
     * @var array<int, string>
     */
    public const DEFAULT_EQUIPMENT_ISSUES = [
        'Sample probe needle clot alarm',
        'Photometer absorption baseline drift',
        'Optical lamp intensity calibration error',
        'Reagent aspiration air bubble trapped',
        'Waste drain sensor blockage alert',
        'Power fluctuation / system cold reboot performed',
        'Centrifuge rotor imbalance / vibration error',
        'Centrifuge lid lock / safety latch fault',
        'Centrifuge RPM / timer calibration drift',
        'ISE electrode slope / calibration error',
        'Hematology background / HGB blank high error',
        'Chamber / block temperature out of range',
        'LIS / printer communication failure',
    ];

    /**
     * Default equipment troubleshooting & resolution actions.
     *
     * @var array<int, string>
     */
    public const DEFAULT_EQUIPMENT_ACTIONS = [
        'Probe de-proteinized with hypochlorite & back-flushed',
        'Cuvette wheel washed and photometer zeroed',
        'Reagent line primed & fluid tubing de-bubbled',
        'Electrode conditioned and 2-point calibration run',
        'Routine weekly decontamination completed',
        'Centrifuge rotor balanced, buckets inspected & lid latch verified',
        'Centrifuge speed / timer checked and test spin passed',
        'Power cycled via UPS & self-test diagnostics passed',
        'Biomedical engineer notified for urgent servicing',
        'Samples switched to backup instrument',
    ];

    /**
     * Comprehensive reagent, kit, and consumable catalog covering all 135 LMS tests.
     *
     * @return array<int, array{item_name: string, category: string, default_brand: string, default_unit: string, default_storage: string, related_tests: string}>
     */
    public static function masterCatalog(): array
    {
        return [
            // ── HEMATOLOGY (Haematology, Coagulation & Blood Bank) ─────────────────────────
            ['item_name' => 'CBC 5-Part Diluent (20L)', 'category' => 'Hematology', 'default_brand' => 'Mindray', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CBC WBC HB BC5000'],
            ['item_name' => 'CBC 5-Part M-52 DIFF Lyse (500ml)', 'category' => 'Hematology', 'default_brand' => 'Mindray', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CBC WBC'],
            ['item_name' => 'CBC 5-Part M-52 LH Lyse (100ml)', 'category' => 'Hematology', 'default_brand' => 'Mindray', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CBC HB'],
            ['item_name' => 'CBC Probe Cleanser / Rinse Solution (50ml)', 'category' => 'Hematology', 'default_brand' => 'Mindray', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CBC BC5000'],
            ['item_name' => 'CBC 3-Level Hematology Control (Low/Norm/High)', 'category' => 'Hematology', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CBC QC'],
            ['item_name' => 'ESR Westergren Pipettes & Citrate Set (100s)', 'category' => 'Hematology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'ESR'],
            ['item_name' => 'Hemoglobin (Drabkin) Cyanmethemoglobin Reagent', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'HB'],
            ['item_name' => 'Giemsa Stain Solution (500ml) — Malaria & Blood Film', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'BLOOD FILM FOR MALARIA BLOOD FLIM LEUKEMIA MICROFILARIASIS LEISHMANIASIS LISHMENIA'],
            ['item_name' => 'Field Stain A & B Rapid Blood Film Kit', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'BLOOD FILM FOR MALARIA BLOOD FLIM'],
            ['item_name' => 'ABO & Rh(D) Blood Grouping Antisera Kit (Anti-A/B/D)', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'BLOOD GROUPING CROSS MATCH BLOOD TRANSFUSION'],
            ['item_name' => 'Anti-Human Globulin (AHG / Coombs) Reagent', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Vial', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CROSS MATCH BLOOD TRANSFUSION'],
            ['item_name' => 'Bovine Serum Albumin (22% BSA) Crossmatch Reagent', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Vial', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CROSS MATCH BLOOD TRANSFUSION'],
            ['item_name' => 'Blood Transfusion Screening Combo Panel (HIV/HBsAg/HCV/TP)', 'category' => 'Hematology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'SCREANING BLOOD TRANSFUSION'],
            ['item_name' => 'Prothrombin Time (PT/INR) Thromboplastin Reagent Kit', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'PT INR BLEEDING TIME COAGULATION'],
            ['item_name' => 'APTT Coagulation Reagent & CaCl2 Kit', 'category' => 'Hematology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'PTT COAGULATION'],
            ['item_name' => 'D-Dimer Quantitative Test Cartridges (25T)', 'category' => 'Hematology', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'D-DIMER COAGULATION'],

            // ── CLINICAL CHEMISTRY (Biochemistry, Electrolytes, Cardiac, Urine & Quantitative) ──
            ['item_name' => 'Glucose (GOD-PAP) Reagent Kit (4x50ml)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'GLUCOSE (RBS) GLUCOSE (FBS)'],
            ['item_name' => 'Creatinine (Jaffe Kinetic) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CREATININE MDRD GFR'],
            ['item_name' => 'Urea / BUN UV Kinetic Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'UREA BUN'],
            ['item_name' => 'ALT / GPT (IFCC) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'GPT ALT'],
            ['item_name' => 'AST / GOT (IFCC) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'GOT AST'],
            ['item_name' => 'Total Bilirubin (DSA) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TOTAL BILIRUBIN'],
            ['item_name' => 'Direct Bilirubin Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'DIRECT BILIRUBIN'],
            ['item_name' => 'Total Cholesterol (CHOD-PAP) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CHOLESTEROL'],
            ['item_name' => 'Triglycerides (GPO-PAP) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TRIGLYCERIDE'],
            ['item_name' => 'HDL Cholesterol Direct Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'HDL CHOLESTEROL'],
            ['item_name' => 'Uric Acid (Uricase-PAP) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'URIC ACID'],
            ['item_name' => 'Total Protein (Biuret) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TOTAL PROTEIN'],
            ['item_name' => 'Albumin (BCG) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ALBUMIN'],
            ['item_name' => 'Alkaline Phosphatase (ALP) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ALP'],
            ['item_name' => 'Calcium (Arsenazo III) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CALCIUM'],
            ['item_name' => 'Magnesium (Xylidyl Blue) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'MAGNESIUM'],
            ['item_name' => 'LDH (Lactate Dehydrogenase) Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'LDH'],
            ['item_name' => 'Amylase (CNPG3) Kinetic Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'AMYLASE'],
            ['item_name' => 'Total Iron & TIBC Ferrozine Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TOTAL IRON'],
            ['item_name' => 'ISE Electrolyte Reagent & Calibrant Pack (Na+/K+/Cl-)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'POTASSIUM (K) SODIUM (NA) CHLORIDE (CI)'],
            ['item_name' => 'Biochemistry Multi-Calibrator & Control Sera (Normal/Path)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Mindray', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'QC CALIBRATION'],
            ['item_name' => 'HbA1c Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'HBAIC HBA1C'],
            ['item_name' => 'Cardiac Troponin I (cTnI) Quantitative Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TROPONIN'],
            ['item_name' => 'CK-MB Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CK-MB'],
            ['item_name' => 'NT-proBNP / BNP Quantitative Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'Pro-BNP BNP'],
            ['item_name' => 'Ferritin Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'FERRITIN'],
            ['item_name' => 'Cystatin C Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CYSTATIN C'],
            ['item_name' => 'C-Peptide Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'C-Peptide'],
            ['item_name' => 'CRP Quantitative FIA Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CRP QUANTITATIVE TEST'],
            ['item_name' => 'Vitamin D (25-OH) Quantitative Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'VITAMIN D'],
            ['item_name' => 'Vitamin B12 Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'VITAMIN B12'],
            ['item_name' => 'Total IgE Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TOTAL IGE IGE'],
            ['item_name' => 'RF IgM Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'RF IGM QUANTITATIVE TEST'],
            ['item_name' => 'ASO Quantitative Turbidimetric Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ASO QUANTITATIVE'],
            ['item_name' => 'Anti-CCP Quantitative Test Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ANTI-CCP'],
            ['item_name' => 'Fecal Calprotectin Quantitative Cartridges (25T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'Calprotectin'],
            ['item_name' => 'Complement C3 Turbidimetric Reagent Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'Complement C3'],
            ['item_name' => 'Anti-dsDNA Quantitative Assay Kit', 'category' => 'Clinical Chemistry', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ANTI-DSDNA'],
            ['item_name' => 'Urine Analysis 10-Parameter Dipstick Strips (100T)', 'category' => 'Clinical Chemistry', 'default_brand' => 'Topcheck', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'URINE ANALYSIS PH'],

            // ── HORMONES (Endocrinology & Tumor Markers) ───────────────────────────────────
            ['item_name' => 'TSH Quantitative Immunoassay Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TSH'],
            ['item_name' => 'Free T4 (FT4) Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'FREE T4'],
            ['item_name' => 'Total T4 Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'T4 TOTAL T4 T4 TOTAL'],
            ['item_name' => 'Free T3 (FT3) Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'FREE T3'],
            ['item_name' => 'Total T3 Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'T3'],
            ['item_name' => 'Prolactin (PRL) Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'PROLACTIN'],
            ['item_name' => 'FSH Quantitative Immunoassay Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'FSH'],
            ['item_name' => 'LH Quantitative Immunoassay Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'LH'],
            ['item_name' => 'Beta-hCG Quantitative Immunoassay Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'HCG'],
            ['item_name' => 'Testosterone Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TESTOSTERONE'],
            ['item_name' => 'AMH (Anti-Mullerian Hormone) Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'AMH'],
            ['item_name' => 'Progesterone Quantitative Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Finecare', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'PROGESTERONE'],
            ['item_name' => 'PSA (Total Prostate Specific Antigen) Cartridges (25T)', 'category' => 'Hormones', 'default_brand' => 'Getein', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'PROSTATE SPECIFIC ANTIGEN PSA PROSTATE (PSA)'],

            // ── SEROLOGY (Rapid Tests, Agglutination & Stool Antigen Kits) ─────────────────
            ['item_name' => 'Typhoid IgM/IgG Rapid Test Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'TYPHOID IGM/IGG'],
            ['item_name' => 'Widal Febrile Antigen Suspension Kit (O/H/AH/BH)', 'category' => 'Serology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'WIDAL TEST'],
            ['item_name' => 'Brucella Abortus & Melitensis Slide Agglutination Kit', 'category' => 'Serology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'BRUCELLA ABORTUS BRUCELLA MELLITENINS'],
            ['item_name' => 'Brucella IgM/IgG Rapid Test Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'Brucella IgM/IgG'],
            ['item_name' => 'HBsAg Hepatitis B Rapid Test Cassette (50T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'HBSAG'],
            ['item_name' => 'HCV Hepatitis C Rapid Test Cassette (40T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'HCV'],
            ['item_name' => 'HIV 1/2 Rapid Screening Test Kit (50T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'HIV HIV-F'],
            ['item_name' => 'H. pylori Serum Antibody Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'H-PYLORI'],
            ['item_name' => 'H. pylori Stool Antigen Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'H-PYLORI STOOL'],
            ['item_name' => 'Salmonella Typhi Stool Antigen Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'S-TYPHI STOOL SALMONELLA TYPHI STOOL ANTIGEN S.TYPHI'],
            ['item_name' => 'HAV Hepatitis A IgM/Stool Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'HAV HAV StTOOL ANTIGEN'],
            ['item_name' => 'Fecal Occult Blood (FOB) Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'FOB'],
            ['item_name' => 'CRP Latex Agglutination Slide Test Kit (100T)', 'category' => 'Serology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'CRP'],
            ['item_name' => 'RF (Rheumatoid Factor) Latex Agglutination Kit (100T)', 'category' => 'Serology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'RF'],
            ['item_name' => 'ASO Latex Agglutination Slide Test Kit (100T)', 'category' => 'Serology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'ASO'],
            ['item_name' => 'Pregnancy (hCG) Urine/Serum Rapid Test Strips (50T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PREGNANCY TEST'],
            ['item_name' => 'Malaria Pf/Pv Antigen Rapid Diagnostic Test (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'MALARIA (RDT)'],
            ['item_name' => 'Syphilis (TP / VDRL) Rapid Test Cassette (40T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'SYPHILS'],
            ['item_name' => 'Dengue NS1 / IgM/IgG Combo Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'DENGUE FEVER IGM/IGG'],
            ['item_name' => 'Chlamydia Antigen Rapid Test Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CHLAMYDIA'],
            ['item_name' => 'Gonorrhea Antigen Rapid Test Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'GONORRHEA'],
            ['item_name' => 'TORCH IgM/IgG Combo Panel (Toxo/Rubella/CMV/HSV)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'TORCH TOXOPLASMA IGM/IGG HSV CMV RUBELLA VIRUS'],
            ['item_name' => 'Leishmania (rK39) Rapid Diagnostic Test (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'LEISHMANIA (RDT) LV'],
            ['item_name' => 'TB Rapid Antibody / LAM Screening Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'TB'],
            ['item_name' => 'PSA Semi-Quantitative Rapid Cassette (25T)', 'category' => 'Serology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PSA serology'],

            // ── MICROBIOLOGY (Cultures, Stains, TB, Stool, Semen, Body Fluids) ────────────
            ['item_name' => 'Blood Agar Base & Nutrient Culture Media (500g)', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PUS C/S THROAT SWAB ABSCESS C/S EAR SWAB NASAL SWAB SYNOVIAL FLUID C/S'],
            ['item_name' => 'MacConkey & CLED Agar Culture Media (500g)', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'URINE C/S STOOL C/S'],
            ['item_name' => 'Sabouraud Dextrose & Chocolate Agar Media (500g)', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'GENITAL SWAB KOH Semen C/S'],
            ['item_name' => 'Mueller-Hinton Agar & Antibiotic Sensitivity Discs Kit', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'URINE C/S STOOL C/S PUS C/S ABSCESS C/S GENITAL SWAB EAR SWAB SYNOVIAL FLUID C/S Semen C/S'],
            ['item_name' => 'Gram Stain Complete Reagent Set (4x250ml)', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'GRAM STAIN GENITAL SWAB PUS C/S BODY FLUIDS'],
            ['item_name' => 'KOH 10% Potassium Hydroxide Microscopy Solution (250ml)', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'KOH'],
            ['item_name' => 'Ziehl-Neelsen (ZN) AFB Stain Kit for TB Sputum', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'SPUTUM'],
            ['item_name' => 'GeneXpert MTB/RIF Ultra Cartridges (10T)', 'category' => 'Microbiology', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Cold Chain (2°C - 8°C)', 'related_tests' => 'SPUTUM'],
            ['item_name' => 'Lugol Iodine & Normal Saline 0.9% Stool Microscopy Set', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'STOOL ANALYSIS'],
            ['item_name' => 'Semen Analysis Eosin-Nigrosin & Diluting Fluid Kit', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'SEMEN ANLYSIS'],
            ['item_name' => 'Body Fluid Cell Count & Rivalta Acetic Acid Reagent Set', 'category' => 'Microbiology', 'default_brand' => 'Spinreact', 'default_unit' => 'Kit', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PLEURAL FLUID ASCITIC FLUID SYNOVIAL FLUID'],

            // ── CONSUMABLE (Tubes, Needles, Slides, Containers, Tips, PPE, Paper) ──────────
            ['item_name' => 'Vacutainer K2-EDTA Purple Top Tubes (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'CBC HBAIC BLOOD GROUPING ESR'],
            ['item_name' => 'Vacutainer Gel & Clot Activator Yellow/Red Tubes (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'BIOCHEMISTRY HORMONES SEROLOGY'],
            ['item_name' => 'Vacutainer Sodium Citrate 3.2% Blue Tubes (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PT INR PTT D-DIMER'],
            ['item_name' => 'Vacutainer Fluoride-Oxalate Grey Tubes (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'GLUCOSE (FBS) GLUCOSE (RBS)'],
            ['item_name' => 'Sterile Urine / Stool / Sputum Sample Cups (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'URINE ANALYSIS URINE C/S STOOL ANALYSIS SPUTUM SEMEN ANLYSIS'],
            ['item_name' => 'Sterile Culture Transport Swabs (Amies Media 100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'THROAT SWAB EAR SWAB NASAL SWAB GENITAL SWAB PUS C/S'],
            ['item_name' => 'Multisample Vacutainer Needles 21G/22G & Holders (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PHLEBOTOMY'],
            ['item_name' => 'Butterfly Blood Collection Sets 23G (50s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PEDIATRIC PHLEBOTOMY'],
            ['item_name' => 'Micropipette Tips Yellow (200uL) & Blue (1000uL) (1000s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'ALL TESTS'],
            ['item_name' => 'Glass Microscope Slides (72s) & Cover Slips (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'URINE STOOL GRAM STAIN BLOOD FILM KOH SEMEN'],
            ['item_name' => 'Immersion Oil 100x Optical Microscope Grade (100ml)', 'category' => 'Consumable', 'default_brand' => 'Spinreact', 'default_unit' => 'Bottle', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'BLOOD FILM GRAM STAIN SPUTUM'],
            ['item_name' => 'Biochemistry Analyzer Reaction Cuvettes & Sample Cups (500s)', 'category' => 'Consumable', 'default_brand' => 'Mindray', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'Mindray BA 88A BS-240'],
            ['item_name' => 'Disposable Sterile Petri Dishes 90mm (100s) & Loops', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'URINE C/S STOOL C/S PUS C/S'],
            ['item_name' => 'Nitrile Examination Gloves Powder-Free (100s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PPE SAFETY'],
            ['item_name' => 'Alcohol Prep Swabs 70% Isopropyl & Tourniquets (200s)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Box', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'PHLEBOTOMY'],
            ['item_name' => 'Blood Collection Bag 450ml CPDA-1', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Piece', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'BLOOD TRANSFUSION'],
            ['item_name' => 'Thermal Printer Paper Rolls for Lab Analyzers (10s)', 'category' => 'Consumable', 'default_brand' => 'Mindray', 'default_unit' => 'Pack', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'Mindray Getein Finecare'],
            ['item_name' => 'Sharps Biohazard Safety Container (5L)', 'category' => 'Consumable', 'default_brand' => 'Topcheck', 'default_unit' => 'Piece', 'default_storage' => 'Ambient (15°C - 25°C)', 'related_tests' => 'SAFETY'],
        ];
    }

    /**
     * Merge master catalog with any custom items saved in Laboratory DepartmentForm.
     *
     * @return array<int, array{item_name: string, category: string, default_brand: string, default_unit: string, default_storage: string, related_tests: string}>
     */
    public static function getCatalog(?DepartmentForm $labForm): array
    {
        $catalog = self::masterCatalog();
        $seen = [];
        foreach ($catalog as $entry) {
            $seen[mb_strtolower(trim($entry['item_name']))] = true;
        }

        $customLists = array_merge(
            $labForm?->dropdown_options['inventory_items'] ?? [],
            $labForm?->dropdown_options['nil_reagents'] ?? []
        );

        foreach ($customLists as $rawName) {
            if (! is_string($rawName)) {
                continue;
            }
            $name = trim($rawName);
            if ($name === '') {
                continue;
            }
            $lower = mb_strtolower($name);
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;
            $catalog[] = [
                'item_name' => $name,
                'category' => self::inferCategory($name),
                'default_brand' => 'Mindray',
                'default_unit' => 'Box',
                'default_storage' => 'Ambient (15°C - 25°C)',
                'related_tests' => '',
            ];
        }

        return $catalog;
    }

    /**
     * Build the full selectable context (catalog, categories, brands, suppliers) for Lab Inventory.
     *
     * @return array{
     *     catalog: array<int, array{item_name: string, category: string, default_brand: string, default_unit: string, default_storage: string, related_tests: string}>,
     *     categories: array<int, string>,
     *     brands: array<int, string>,
     *     suppliers: array<int, string>
     * }
     */
    public static function getContext(?DepartmentForm $labForm): array
    {
        $options = $labForm?->dropdown_options ?? [];

        return [
            'catalog' => self::getCatalog($labForm),
            'categories' => ! empty($options['inventory_categories']) && is_array($options['inventory_categories'])
                ? array_values($options['inventory_categories'])
                : self::DEFAULT_CATEGORIES,
            'brands' => ! empty($options['brands']) && is_array($options['brands'])
                ? array_values($options['brands'])
                : self::DEFAULT_BRANDS,
            'suppliers' => ! empty($options['suppliers']) && is_array($options['suppliers'])
                ? array_values($options['suppliers'])
                : self::DEFAULT_SUPPLIERS,
        ];
    }

    /**
     * Automatically infer one of the 6 standard lab inventory categories from an item name.
     */
    public static function inferCategory(string $itemName): string
    {
        $n = mb_strtolower(trim($itemName));

        if (preg_match('/\b(tube|vacutainer|needle|syringe|glove|tip|slide|cover\s*slip|cup|container|lancet|swab|pipette|oil|tourniquet|alcohol|cotton|cuvette|petri|loop|sharps|paper\s*roll|bag)\b/i', $n)) {
            return 'Consumable';
        }
        if (preg_match('/\b(tsh|ft4|ft3|t3|t4|prolactin|prl|fsh|lh|hcg|beta-hcg|testosterone|amh|progesterone|psa|hormone)\b/i', $n)) {
            return 'Hormones';
        }
        if (preg_match('/\b(cbc|diluent|lyse|cleanser|esr|hemoglobin|hb|giemsa|field\s*stain|blood\s*group|antisera|coombs|ahg|crossmatch|pt|inr|aptt|ptt|d-dimer|coagul|hematology|haematology)\b/i', $n)) {
            return 'Hematology';
        }
        if (preg_match('/\b(agar|media|broth|culture|gram|koh|ziehl|zn|afb|sputum|genexpert|lugol|semen|eosin|nigrosin|rivalta|disc|sensitivity|microbi)\b/i', $n)) {
            return 'Microbiology';
        }
        if (preg_match('/\b(typhoid|widal|brucella|hbsag|hcv|hiv|pylori|rf|aso|crp\s*latex|pregnancy|malaria\s*rdt|syphilis|vdrl|dengue|hav|chlamydia|gonorrhea|torch|toxo|rubella|cmv|hsv|leishmania|fob|rapid|serology|cassette)\b/i', $n)) {
            return 'Serology';
        }

        return 'Clinical Chemistry';
    }

    /**
     * Retrieve merged Laboratory Operations dropdown lists (combining defaults with saved custom entries).
     *
     * @return array{
     *     analyzers: array<int, string>,
     *     delay_reasons: array<int, string>,
     *     incomplete_statuses: array<int, string>,
     *     action_required_options: array<int, string>,
     *     equipment_issues: array<int, string>,
     *     equipment_actions: array<int, string>
     * }
     */
    public static function getOperationsOptions(?DepartmentForm $labForm): array
    {
        $options = $labForm?->dropdown_options ?? [];

        return [
            'analyzers' => self::mergeUniqueStrings(self::DEFAULT_ANALYZERS, is_array($options['analyzers'] ?? null) ? $options['analyzers'] : []),
            'delay_reasons' => self::mergeUniqueStrings(self::DEFAULT_DELAY_REASONS, is_array($options['delay_reasons'] ?? null) ? $options['delay_reasons'] : []),
            'incomplete_statuses' => self::mergeUniqueStrings(self::DEFAULT_INCOMPLETE_STATUSES, is_array($options['incomplete_statuses'] ?? null) ? $options['incomplete_statuses'] : []),
            'action_required_options' => self::mergeUniqueStrings(self::DEFAULT_ACTION_REQUIRED_OPTIONS, is_array($options['action_required_options'] ?? null) ? $options['action_required_options'] : []),
            'equipment_issues' => self::mergeUniqueStrings(self::DEFAULT_EQUIPMENT_ISSUES, is_array($options['equipment_issues'] ?? null) ? $options['equipment_issues'] : []),
            'equipment_actions' => self::mergeUniqueStrings(self::DEFAULT_EQUIPMENT_ACTIONS, is_array($options['equipment_actions'] ?? null) ? $options['equipment_actions'] : []),
        ];
    }

    /**
     * Merge two string lists without case-insensitive duplicates, keeping saved/custom entries intact.
     *
     * @param  array<int, mixed>  $base
     * @param  array<int, mixed>  $extra
     * @return array<int, string>
     */
    public static function mergeUniqueStrings(array $base, array $extra): array
    {
        $merged = [];
        $seen = [];

        foreach (array_merge($base, $extra) as $raw) {
            if (! is_string($raw)) {
                continue;
            }
            $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
            if ($clean === '') {
                continue;
            }
            $lower = mb_strtolower($clean);
            if (! isset($seen[$lower])) {
                $seen[$lower] = true;
                $merged[] = $clean;
            }
        }

        return $merged;
    }
}
