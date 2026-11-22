# IPCRS (v2)

Laravel 13 + Vue 3 + Inertia 3 + Tailwind v4 + MySQL. See `README.md` for setup.

- JavaScript only, no TypeScript. Business logic in the backend; Vue pages render props.
- Replaces the legacy Performance Management System / IPCRS (`../ipcrs`, plain PHP
  inside the old IMIS, shared database `netu_*` tables). That folder is reference
  only; never edit it. `../ipcrs/ipcrs_new_db.sql` is a dump of its data.
- A separate app under the IMIS hub (`../new-imis`), port 8060, IMIS application id 20
  ("PMS"). Everyone signs in only through IMIS SSO (`Auth\ImisSsoController`, same
  contract as `../ict-srts-v2`). Never add a password sign-in.
- Roles come from IMIS `application_roles.code` (`App\Enums\UserRole`): `staff` (the ratee: an
  IPCR is never created by them), `unit_head` (owns a DPCR/FOPCR and is the immediate supervisor who prepares and rates the IPCRs
  cascaded from it), `management` (owns the OPCR, reads every form, can act as Head of Office), `admin` (templates). Higher roles inherit lower ones.
  The legacy in-app user-management page is gone: roles are granted in IMIS only.
- `users` rows are stubs from IMIS (`imis_user_id`), created at sign-in or when someone is
  picked in the editor (`Support\Pcr\People::adopt`, from IMIS's employee list).

## The forms

Four kinds (`App\Enums\FormKind`), one cascade: **OPCR** (management) -> **DPCR** (division
head) or **FOPCR** (field office/satellite head, chosen by the person's office name) ->
**IPCR** (staff). Each row of a parent names the people it is cascaded to
(`cascade_users`, user ids); `Support\Pcr\Cascade` creates one draft child per person with
only their rows, tagged `__origin_row_ref` / `__locked_from_parent`, and recascade pushes
later changes down. An OPCR is only cascaded then completed; DPCR/FOPCR/IPCR are submitted
to a reviewer (the owner of the form they came from, else the named supervisor).
Statuses and legal moves: `FormKind::transitions()`; all moves go through
`Support\Pcr\Workflow` (throws `RuntimeException` with a message fit to show);
`PcrFormPolicy` decides who may try.

- A form's layout is data: `form_templates.schema` (`fields`: key, label, data_type,
  entry_type target/accomplishment/both, `cascadable`, `tuple_values`, `sub_fields`,
  calculated `formula`). A template is frozen to `form_template_versions` when a form leaves
  draft, so old forms print as filed. Content is `pcr_forms.data`, keyed by function
  (`core`/`support`/`strategic`, `form_functions`) plus `comments`, `approval`, `return`.
- `Workflow::save` re-applies a cascaded row's cascadable columns and refuses to drop
  cascaded rows, whatever the browser sent; `Computed::apply` evaluates the template's
  rating formulas (`FormulaEvaluator`, ported from legacy, no eval) server-side.
- Final rating: `Rating::finalAverage` weighted by `Weights::distribution` (core is
  80%/60% when 2/3 functions are active, the rest shared equally).
- People named on a form are frozen `signatories` (a snapshot of the person, or a guest
  with no account); legacy `netu_user_record` + `netu_guest_record` were merged into it.
- `ipcrs:import-legacy` is idempotent (matches on `legacy_id`). Reads the legacy `netu_*`
  tables (`LEGACY_DB_*`) and IMIS (`IMIS_DB_*`, read only) to map legacy user ids to IMIS
  accounts via `users.legacy_id`; rewrites cascade user ids, form ids and the OPCR/DPCR
  marker generations. Forms whose owner IMIS cannot resolve are skipped and listed.
  Run locally against `ipcrs_legacy` (loaded from the dump): 176 of 185 forms.
- `/api/imis/summary` is the Executive Dashboard feed (`IMIS_FEED_KEY`).

## Also built

Admin (permission `administer`): template create/copy/rename/delete/activate and a column editor
(`Support\Pcr\Schema`, formula check), Summary of Standards, function weights. Copy-from
(`Support\Pcr\CopyForm`, `forms.copy`: targets-only or everything, becomes the copier's own draft). Reviewer
suggestions per row (`Workflow::suggest`, only while for_approval, cleared on resubmit). Print page
mirrors the legacy PDF (`FormPresenter::forPrint`); `Support\Pcr\Export` renders it as PDF (dompdf,
Legal landscape) or Excel (phpspreadsheet) from the same data. phpspreadsheet advisories (ODS/XML readers,
external images) do not apply: we only write workbooks.

Form history viewer (`forms.history`, from `form_revisions`) and the group report (`forms.report`: a zip of PDFs
or workbooks of exactly the list the person is looking at, via `Support\Pcr\FormList`, capped at 100). People are found
through IMIS's `GET /api/v1/ipcrs/employees` (`IPCRS_API_TOKEN` in new-imis, `IMIS_EMPLOYEES_*` here).

Header fields (`Schema::saveHeaderField`, editor on the template page): form-level inputs kept at the root of a form's data,
shown above the table, calculated ones worked out in `Computed::headers`; keys that the form already uses are refused.

## The SPMS process (CSC MC No. 06, s. 2012; the PDF is in this folder: `mc6s2012SPMSguide.pdf`)

Four stages: planning and commitment, monitoring and coaching, review and evaluation, rewarding and development planning.

- **An IPCR is never created directly** (`PcrFormPolicy::create` is false for it): the unit head cascades it from their DPCR/FOPCR.
  The unit head (the immediate supervisor, the cascading parent's owner, `approverId()`) prepares and edits it; the ratee (staff) only
  commits and confirms. The Head of Office (the `office_head` signatory, or management) approves. **No self-rating**: the supervisor
  rates from records of accomplishment.
- Plan: supervisor prepares -> ratee `commit` (`data.signoffs.commit`, voided if the targets change) -> supervisor `submit` -> Head of
  Office approves or returns. An individual standard is never lower than the office's: cascaded columns stay locked.
- After the period (`accomplishment_status`): supervisor rates (merge-safe, targets frozen) -> ratee confirms the assessment was
  discussed (`signoffs.discussed`, voided if the rating changes) -> supervisor submits -> Head of Office gives the final rating.
- Rating period: semi-annual; a custom one is 90 to 366 days (`Support\Pcr\Period`). Scale 1 to 5; `Rating::adjectival` cuts at 4.5/3.5/2.5/1.5.
- Summary List of Individual Performance Ratings (Annex E): `/reports/ratings`, flags a unit whose staff average exceeds its own rating.
- Professional Development Plan (Annex K): required for a final rating below 2.5, due a month after the period (`DevelopmentPlan`).
- Monitoring and Coaching Journal (Annex H): `/journal`, kept by unit heads by quarter (`CoachingEntry`).
- **Performance Management Team**: not a role here. Whoever is an active member (today) of the IMIS committee whose short name is
  `IPCRS_PMT_COMMITTEE` there (default `PMT`, managed at IMIS admin/committees) is sent as `pmt_member` and `pmt_position` (the position written in the committee, e.g. "Secretariat, Alternate", shown beside their name instead of "PMT member") at sign-in (and in the
  employees feed, synced daily) and stored on `users.pmt_member`. A PMT member reads every form, list, print/export and the
  Summary of ratings (gates `monitor`, `ratings`, `pmt`) and changes nothing, whatever their IMIS role. Add or remove members in IMIS only.

## Not built yet

Browser verification of the Vue pages (never clicked through). SPMS gaps still open (they need decisions): what the PMT *decides* (it can see ratings now, but validating Outstanding ratings, calibrating office ratings and hearing appeals within 10 days, deciding in one month, are not built) and an HRMO role, OPCR approval and rating by the Planning Office, PMT and Head of Agency, SPMS calendar deadlines with overdue flags, proof-of-performance attachments, competency assessment and critical incidents (can be template header fields), quarterly accomplishment reports, and the travel/detail rating rules.
