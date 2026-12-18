# Report autosave: rules

Applies to `POST /reports/autosave` (`DepartmentReportController::autosaveDraft`) and
`resources/views/reports/forms/partials/autosave-sync.blade.php`.

1. **Opening a form never creates a report.** The browser sends `has_user_changes=1` only when the report data
   differs from what was loaded or last saved. The server refuses to create a report without it (response
   `{"ok": true, "skipped": "no_changes"}`). The explicit "Save Draft" button always counts as a change.
2. **Date and shift selectors are not edits.** They are excluded from the change check. In create mode the page
   always saves under the date and shift it was opened with, even during navigation (`pagehide`).
3. **A `report_id` is authoritative.** Autosave updates that report. It never creates a copy under another shift.
   In edit mode the shift of the same report may be corrected; it fails with `409 shift_conflict` if another
   report already holds that shift. A different department or date returns `409 report_mismatch`.
4. **No side effects.** Autosave writes only `form_data`, `lead_staff_name`, `shift`, `form_code` and
   `summary_metrics`. Dropdown catalogs, lab inventory items and supply orders are synced only when a report is
   submitted (or approved).
5. **Optimistic locking.** Forms carry `data-report-version` (the `updated_at` timestamp). A stale value returns
   `409 stale_version`; the client stops autosaving and asks the user to reload.
6. **Counted reports.** KPIs, cross-department audits and lab trend charts read only `submitted` and `approved`
   reports (`DailyReport::counted()`). The dashboard and cutoff grid choose one report per department with
   `DailyReport::representativeByDepartment()` (approved, submitted, returned, draft; newest first).

## Cleaning existing data

```
php artisan reports:cleanup-blank-drafts          # dry run
php artisan reports:cleanup-blank-drafts --apply  # deletes, after writing a JSON backup to storage/app/backups
```

Only blank drafts that duplicate another report for the same department and date are removed.
