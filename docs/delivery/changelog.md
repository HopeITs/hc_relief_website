# سجل التنفيذ — F2F Web

## M0 — الأساس التخطيطي (2026-12-08)
**ما نُفذ**
- فرع `rebuild` جديد بلا تاريخ مشترك مع `main` (لا يحمل بيانات المستفيدين الموجودة في `main`).
- خطة إعادة البناء المعتمدة: `docs/planning/rebuild-plan-2026-12.md`.
- هيكل قاعدة حلب القديمة بلا بيانات: `docs/planning/legacy/legacy-schema.sql` (106 جداول)،
  الإجراءات المخزنة `legacy-routines.sql` (بدون DEFINER)، وعدد الصفوف `legacy-row-counts.tsv`.
- `.gitignore` يمنع رفع أي نسخة قاعدة أو ملفات PDF/Excel.

**كيف يُفحص**
- `git ls-files` لا يُظهر أي `.zip` أو `.xlsx` أو `.pdf` أو نسخة بيانات.
- `grep -c "^CREATE TABLE" docs/planning/legacy/legacy-schema.sql` = 106.

**التالي:** M1 — المخطط الموحّد JSON وكتالوج أسئلة الزيارة ومواصفة التحويل.
