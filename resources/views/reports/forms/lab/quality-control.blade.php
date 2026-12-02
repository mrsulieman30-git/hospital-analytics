{{-- =========================================================================
     TAB 3: SEPARATED STANDALONE QUALITY CONTROL PORTAL LAUNCHER
     ========================================================================= --}}
<div class="hc-card p-6 border border-[var(--hc-border)] space-y-5">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 pb-4 border-b border-[var(--hc-border)]">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-[var(--hc-purple)] text-white flex items-center justify-center shrink-0">
                <i data-lucide="flask-conical" class="w-5 h-5"></i>
            </div>
            <div>
                <span class="hc-badge hc-badge-purple font-mono text-[10px]">SEPARATE QC MODULE &bull; ANL-QC-01</span>
                <h3 class="text-base font-bold text-[var(--hc-text)] mt-1">
                    Section F — Quality Control (QC) Is Now a Separate Standalone Report
                </h3>
                <p class="text-xs text-[var(--hc-text-muted)] mt-0.5 max-w-2xl">
                    Quality Control runs are excluded from the Daily Laboratory Analytics Report (<code>ANL-LAB-04</code>).
                    All QC tests remain frozen until you individually select a test, log its measured absorption, and review the automated comparison and 30-reading trend analysis.
                </p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-3">
            <div class="font-bold text-sm text-[var(--hc-text)]">1. Log Standalone QC Report</div>
            <p class="text-[var(--hc-text-muted)] leading-relaxed">
                Select specific test(s) to unlock QC entry, view automatic comparison against the prior QC run, and check cumulative 30-reading skewing, deviating, or fixed offset patterns. Only entered tests are saved.
            </p>
            <a href="{{ route('lab.qc.index') }}" class="btn btn-primary btn-sm font-bold inline-flex items-center gap-1.5">
                <i data-lucide="unlock" class="w-4 h-4"></i>
                <span>Open Standalone QC Register</span>
            </a>
        </div>

        <div class="p-4 rounded-xl border border-[var(--hc-border)] bg-[var(--hc-surface-alt)] space-y-3">
            <div class="font-bold text-sm text-[var(--hc-text)]">2. Master Comprehensive QC Report &amp; Reminders</div>
            <p class="text-[var(--hc-text-muted)] leading-relaxed">
                Generate a full longitudinal Master QC Report summarizing all QC reports, test-by-test statuses, 30-run statistics, and explicit compliance reminders for tests that have never been QC'd before.
            </p>
            <a href="{{ route('lab.qc.master') }}" class="btn btn-secondary btn-sm font-bold inline-flex items-center gap-1.5">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                <span>Generate Master QC Report</span>
            </a>
        </div>
    </div>
</div>
