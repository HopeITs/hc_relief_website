# عقود دمج وحدات M4

- البداية: دفعة M3 المعتمدة v4، مستقلة عن تغييرات الثيم والشعارات المحلية الموجودة قبل T03. لا تحمل قاعدة الموقع بيانات العينة الحقيقية.
- التنفيذ متسلسل في checkout الحالي؛ لا توجد فروع تنفيذ متوازية. في هذا المسار يتولى منفّذ الوحدة دمج مساراتها، مع إبقاء تعديلات الواجهة الموجودة والمحافظة على أسماء الروابط في `Navigation`.
- الوحدة T03 تملك `app/Services/Accounts` و`app/Livewire/Accounts` و`resources/views/livewire/accounts` وملفي `lang/{ar,en}/accounts.php` واختباراتها.
- مسار T03: `/{locale}/admin/accounts` باسم `admin.accounts.index` داخل middleware الدخول والمراكز الموجود. مسار المراكز: `/{locale}/admin/centers` باسم `admin.centers.index`.
- الصلاحية: `accounts.manage` في المركز المقصود، يعاد التحقق منها لكل عرض وكتابة داخل الخدمة، بما فيها طلبات Livewire. عرض الحسابات يقتصر على الحسابات المرتبطة بمراكز الإدارة المسموح بها.
- الحسابات عالمية؛ لا يغيّر مدير مركز بيانات حساب مشترك أو كلمة مروره أو تفعيله إذا كان مرتبطاً بمركز خارج نطاق إدارته. يمكنه إدارة أدواره في مركزه فقط.
- خدمات T03 تستهلك `AccountAccess` و`AccessRoles` و`AccountAuditTrail` الحالية دون تبديل عقدها. تغييرات المنح ذرية ومدققة، وتُحمى آخر إدارة فعالة لكل مركز.
- لا حذف نهائي للحسابات أو المراكز. المراكز الحالية قابلة لعرض وتعديل الاسم فقط ضمن نطاق الإدارة؛ إنشاء مركز يمنح منشئه دور الإدارة داخله بشكل ذري. المركز نفسه يعطل بعد التأكد من وجود مركز إدارة فعال آخر لمنفذ العملية.
- لا تعديل يدوي للنماذج والمخطط المولّدين، ولا تغيير لملفات الترجمة أو CSS العامة ضمن T03؛ تستخدم الوحدة الثيم المعتمد وملفات ترجمتها الخاصة.

## T04 — القوائم والبرامج

- الملكية: `app/Services/Lookups` و`app/Livewire/Lookups` و`resources/views/livewire/lookups` و`lang/{ar,en}/lookups.php` و`tests/Feature/LookupEditorTest.php`.
- المسار: `/{locale}/lookups` باسم `lookups.index` داخل حراس الدخول والحساب والمراكز الحاليين، ومتصل برابط `Navigation` الموجود.
- `LookupCatalog` يقرأ المخطط المعتمد ويتحقق من بصمته: 36 قائمة مسمّاة + البرامج. يستبعد خريطة النقل والجداول التشغيلية والأرشيف؛ لا تُعدّل النماذج أو الـ migrations المولّدة.
- `LookupEditor::rows/find/save/delete` تستقبل الحساب والمركز والجدول، وتفرض `lookups.manage` من جديد في كل استدعاء. المناطق والزوار مقيدان بالمركز المحدد. بقية القوائم والبرامج مشتركة: صلاحية إدارة القوائم في المركز المحدد تجيز تحريرها، وتظهر رسالة توضّح أن التغيير يشمل جميع المراكز.
- الحقول المسموحة مشتقة من المخطط: الاسمان، الترتيب، التفعيل، والخصائص الإضافية للمرض والحالة والعمر والبرنامج. رمز نوع الزيارة الموجود ثابت للحفاظ على هوية الاستبيان. حقل `logo_path` لا يقبل مساراً من النموذج؛ رفع الشعارات وتنزيلها عبر خدمة T05 الخاصة.
- الحفظ والحذف مع التدقيق في معاملة واحدة. الحذف مرفوض عند وجود أي مرجع في المخطط، ولو في مركز آخر أو سجل محذوف منطقياً، أو في `lookup_legacy_map`. التعطيل متاح دون مسح التاريخ.
- لا تُضاف أنواع أسئلة أو قواعد أهلية أو حقول مخطط ضمن هذه الوحدة. ترتيب العرض رقمي مع فصل التعادل بالمعرّف، والبحث بالاسمين مع صفحات من 25 قيمة.

## T05 — المرفقات الخاصة (معمّمة في المخطط v5)

- الملكية: `app/Services/Attachments/AttachmentStore.php` و`app/Http/Controllers/AttachmentController.php` و`app/Livewire/Attachments/{Panel,Index,Logo}.php` و`resources/views/livewire/attachments` و`resources/views/components/attachments/button.blade.php` و`lang/{ar,en}/attachments.php` و`tests/Feature/{AttachmentsTest,AttachmentLinksTest}.php`.
- التخزين حسب v5: جدول `attachments`، كل ملف تابع لسجل واحد من سبعة (`AttachmentStore::OWNERS`): عائلة، فرد، زيارة، جهة، برنامج/ممول، توزيع (واختيارياً جهة منه عبر `distribution_partner_id`)، شكوى. معه تصنيف من `attachment_categories` (قائمة تُحرَّر من «القوائم والبرامج»؛ `applies_to` يحدد الأقسام التي يظهر فيها) وعنوان وملاحظة وتاريخ الوثيقة. والشعارات في `logo_path` للجهات والبرامج. التوقيع `payout_list_items.signature_path` تملكه T18.
- القرص الخاص `local`؛ لا رابط عام. المسار `attachments/{center}/{families|people|visits|partners|programs|distributions|complaints}/{id}/{ulid}.{ext}`، والشعارات `logos/{center}/partners/{id}/…` و`logos/programs/{id}/…`.
- المسارات: `/{locale}/attachments` (الصفحة المركزية `attachments.index`)، و`/{locale}/attachments/{id}` (`attachments.show`، و`?download=1` للتحميل)، و`/{locale}/logos/{partner|program}/{id}`.
- الصلاحيات تُفحص في الخدمة لكل استدعاء بصلاحية قسم السجل في مركز الملف: `families|people|visits|partners|distributions|complaints.view` للعرض و`.manage` للرفع والتعديل والإزالة. ملفات البرنامج يقرؤها أي حساب في المركز ويغيّرها `lookups.manage`. ملف من مركز أو قسم غير مسموح يُجاب بـ 404 ويُسجَّل كمرفوض.
- الفحص: النوع من محتوى الملف (`finfo`)، PDF/JPG/PNG/WEBP حتى 10 ميغابايت؛ الشعارات JPG/PNG/WEBP حتى 2 ميغابايت. التصنيف يجب أن يناسب القسم، والعنوان حتى 150، والملاحظة حتى 5000، وتاريخ الوثيقة ليس في المستقبل.
- لا فقدان بيانات: الإزالة حذف منطقي ويبقى الملف. الرفع والتعديل والإزالة والتحميل وتغيير الشعار تُسجَّل في `account_audit_events` (`subject_type = attachments`).
- التضمين في أي شاشة: الزر `<x-attachments.button owner="family" :id :center :count :name />` بجانب السجل، و`<livewire:attachments.panel />` مرة واحدة في الصفحة. العدّ لأزرار قائمة: `AttachmentStore::counts($actor, $center, $owner, $ids)`. الصفحة التي فيها أزرار تستمع لـ `attachments-changed` لتحديث العدّ.

## T12 — ربط المرفقات بالأقسام

- مربوط ومختبر: الجهات (زر في كل صف)، البرامج في «القوائم والبرامج» (زر في كل صف، مع الشعار في المحرر)، ملف العائلة، ملف الفرد، الزيارة، والصفحة المركزية «المرفقات» (كل ما يحق للحساب رؤيته، مع فلاتر وإضافة مرفق لأي سجل عبر اختيار القسم والسجل).
- ملف الفرد والزيارة يستخدمان `attachments.panel` مرة واحدة، و`attachments-changed` يعيد حساب العداد. العرض والرفع يمران عبر صلاحيات `people.view/manage` أو `visits.view/manage` في مركز السجل، بما في ذلك رفض معرّف من مركز آخر.
- اكتمل ربط التوزيع وجهاته في `Distributions/Setup/Index` (مع `:partner`) والشكوى في `Complaints/Show`. كلاهما يستمع لـ `attachments-changed` لإعادة حساب العدّاد بعد الرفع والإزالة؛ زر الجهة يفتح الملفات العامة للتوزيع وملفات تلك الجهة فقط.
- فحص الإغلاق 2026-12-10: رفع وتنزيل وإزالة وتحديث العدّادات، عزل الجهات والمراكز ومنع الكتابة لدور القراءة فقط في `AttachmentLinksTest`. أُصلح استعلام أسماء الجهات بالإنكليزية في لوحة المرفقات باستخدام اسم عمود صريح قبل `pluck`؛ لا تغيير في عقد التخزين أو المخطط.

## T06 — أدوات القوائم والبحث العربي والتصدير الخاص

- الملكية: `app/Support/TableTools`، `app/Services/Exports`، `app/Livewire/Concerns/WithTable.php`، `app/Http/Controllers/TableExportController.php`، `resources/views/components/table/*`، `lang/{ar,en}/tables.php`، قسم T06 في `resources/css/modules/tables.css`، واختبارات `tests/Feature/TableToolsTest.php` و`tests/Support`.
- **العقد:** كل قائمة قابلة للبحث والتصدير تكتب صنفاً يرث `TableDefinition`: `key()` و`title()` و`capability()` (صلاحية العرض) و`centerColumn()` و`base()` (FROM والروابط والصفوف المستبعدة) و`columns()` و`filters()` و`defaultOrder()` (ينتهي بعمود فريد)، واختيارياً `searchAlso()` و`exportName()`.
  - `Column`: مفتاح وعنوان ترجمة وتعبير SQL من الكود، و`sortable` و`searchable` و`numeric` و`visible`، و`capability` لعمود حساس (الهاتف: `contacts.view`)، و`value` لقيمة محسوبة.
  - `Filter`: قيم مسموحة تُحسب لمراكز القائمة؛ أي قيمة أخرى تُسقط.
- **القواعد المشتركة (`TableQuery`):** الصفوف من مراكز يملك فيها الحساب صلاحية القائمة فقط، وللتصدير معها `reports.export` في المركز نفسه. العمود أو الفلتر ذو الصلاحية يظهر فقط إذا ملكها الحساب في كل مراكز القائمة، ولا يُبحث فيه أو يُرتب به دونها. الطلب لا يرسل SQL أبداً؛ مفاتيح الأعمدة والفلاتر والترتيب تُقبل من القائمة البيضاء فقط.
- **البحث العربي (`TableSearch`):** طيّ أ/إ/آ/ٱ←ا، ة←ه، ى←ي، ؤ←و، ئ←ي، وحذف التطويل والحركات، والأرقام العربية-الهندية تُقرأ 0-9. كل كلمة (حتى 6) يجب أن توجد في أحد الأعمدة. `%` و`_` حرفيان. البيانات لا تتغير؛ المقارنة فقط.
- **الشاشة:** المكوّن يستخدم `WithTable` ويعيد `tableDefinition()`، والقالب `<x-table.tools>` و`<x-table.grid>` (أو صفوفه الخاصة) من `$this->table()`. الترتيب: الأصلي ← تصاعدي ← تنازلي ← الأصلي، والفارغ أخيراً.
- **التصدير:** `GET /{locale}/exports/{list}?snapshot=…&format=xlsx|csv` باسم `exports.table` (حد 30 طلباً في الدقيقة). حالة القائمة تنتقل برمز وحيد الاستخدام لخمس دقائق مربوط بالحساب والقائمة (`ExportSnapshot`)؛ نص البحث لا يظهر في أي عنوان. الملف بنفس صفوف الشاشة وأعمدتها وترتيبها، حتى 50,000 سطر. Excel بخلايا نصية (لا صيغ)، وCSV بـ BOM وفاصلة عليا قبل `= + - @`.
- **التدقيق:** كل محاولة تُسجل `exports.table` في `account_audit_events`: `denied` أو `failed` (أكبر من الحد) أو `succeeded` مع القائمة والصيغة وعدد الصفوف والمراكز والأعمدة والترتيب وقيم الفلاتر؛ نص البحث لا يُخزن، يُسجل `search` كمخفي. تسجيل كتابات الوحدات يبقى عبر `AccountAuditTrail::record()` و`changes()` الحاليين.
- **التسجيل:** الوحدة تضيف صنف قائمتها إلى `TableRegistry::LISTS` عند دمج شاشتها؛ قائمة غير مسجلة يُجاب تصديرها بـ 404.

## T09 — الجهات وروابطها بالبرامج

- الملكية: `app/Services/Partners/PartnerDirectory.php` و`app/Livewire/Partners/Index.php` و`resources/views/livewire/partners` و`lang/{ar,en}/partners.php` و`tests/Feature/PartnersTest.php`.
- المسار: `/{locale}/partners` باسم `partners.index` (الرابط الموجود في `Navigation`). المرشحات في الرابط: `q` و`group` و`program` و`status`.
- في v4 صار «المانح» `programs` (يحرر في T04)، و`partner_donor` صار `partner_programs`؛ مجموعات الجهات قائمة في T04. T09 تدير `partners` و`partner_programs` فقط، والشعار عبر مكوّن T05.
- الصلاحيات: `partners.view` للعرض و`partners.manage` للكتابة في المركز المحدد، تُعاد في كل استدعاء للخدمة. جهة أو رابط من مركز آخر يجاب بـ 404.
- الجهة: الاسم العربي إلزامي وفريد ضمن المركز بين غير المحذوفة؛ المجموعة إلزامية كما في المكتبي (الجهات المنقولة بلا مجموعة تحتاج اختيارها عند أول حفظ)؛ الاسم الإنجليزي بلا حروف عربية. الإنشاء والتعديل مدققان، والحفظ دون تغيير لا يسجل.
- حماية تمويل العائلات: لا يُعطّل رابط أو جهة تُموَّل عبرها عائلات فعّالة الآن (يُنقل التمويل أولاً في T11). لا يُزال رابط استخدمته أي عائلة أو توزيع يوماً؛ يُعطّل فقط. إعادة ربط برنامج أزيل سابقاً تعيد الصف نفسه (الزوج فريد).
- الحذف منطقي فقط، ولجهة بلا روابط قائمة ولا إقفالات سنوية ولا تعديلات أرصدة.
- العمليات المدققة: `partners.created/updated/deleted` و`partners.program_linked/link_updated/link_removed`.
- واجهات للوحدات التالية: `PartnerDirectory::list/find` تعيد الروابط مع عدد العائلات الممولة والتوزيعات لكل رابط؛ T11 وT15 تقرآن `partner_programs` الفعّالة ولا تعدّلان قواعد هذه الوحدة.

## T07 — خدمات العائلات

- الملكية: `app/Services/Families` و`lang/{ar,en}/families.php` و`tests/Feature/Family{Services,Consistency}Test.php`. لا مسارات أو شاشات جديدة؛ شاشات T08 تستهلك هذه الخدمات، وقائمتها تستخدم عقد T06.
- `FamilyService::save(Account $actor, int $center, ?int $id, array $input): int`: إنشاء عند `id=null`، وتحديث جزئي عند وجوده، وإرجاع المعرّف. الصلاحية `families.manage` في المركز المقصود. لا يُقبل نقل العائلة بين المراكز أو كتابة معرّفات النقل أو المؤلفين أو تواريخ النظام من النموذج.
- `FamilyService::profile($actor, $center, $id): array`: يتطلب `families.view` ويعيد `family` و`flags` و`cohabitations` و`can_view_contacts`. كل عنصر سكن يحتوي `id` للرابط و`family_id` للعائلة الأخرى و`code` و`note`، وتظهر العلاقة من الطرفين. يرفض المركز غير المخوّل بـ403 والمعرّف الغائب/المحذوف/التابع لمركز آخر بـ404، حتى خارج سياق HTTP.
- الهاتفان `mobile` و`landline` يخرجان بقيمة NULL دون `contacts.view`. على T08 إسقاط الحقلين من حمولة الحفظ عند غياب هذه الصلاحية؛ وجود أي منهما في الحمولة يُرفض حتى لو لم تتغير قيمته. التدقيق يسجل تغير الهاتف دون رقمه.
- `FamilyService::lookups($actor, $center, ?$familyId): array`: قوائم الطوائف والمناطق النشطة مرتبة؛ تُضاف القيمة المعطلة التي اختارتها العائلة نفسها سابقاً عند التحرير. المناطق من المركز المحدد فقط. لا اختيار جديد لقيمة معطلة، ولا فقدان للقيم المستوردة عند تحديث حقل آخر.
- رمز العائلة مطلوب وفريد ضمن المركز، بما فيه العائلات المحذوفة منطقياً. الأطوال والأنواع مطابقة للمخطط؛ الطابق يقبل القيم السالبة، والإحداثيات ضمن المجال وبحد أقصى ست خانات عشرية، وتُدخل أو تُمسح كزوج. الحقول النصية TEXT تُفحص بالبايت أيضاً.
- `FamilyFlags::set($actor, $center, $familyId, ['flag'=>…, 'is_on'=>bool, 'note'=>?string]): int` يضبط الحالة المطلوبة، ولا يعكس نسخة قديمة من المتصفح. الأعلام الحصرية: `evaluation/approval/pdm/pvm`؛ لا إنشاء تقييم أو تغيير تمويل. كل تبديل يضيف حدثاً بتاريخ العملية والموظف؛ تصحيح الملاحظة فقط مدقق دون تزوير تاريخ التبديل. إعادة الطلب المطابق لا تكرر الحدث. الملاحظة المحذوفة من الحمولة تُحفظ كما هي، وNULL يمسحها.
- `FamilyFlags::history($actor, $center, $familyId)` يتطلب `families.view` ويعيد صفحات من 25 حدثاً، الأحدث أولاً. لا واجهة لتعديل الأحداث القديمة. تُحفظ حقول النقل وهوية الصف عند استعادة علم محذوف منطقياً.
- `FamilyCohabitations::set($actor, $center, $familyId, $otherId, ['is_on'=>bool, 'note'=>?string]): ?int` يتطلب `families.manage`. العائلتان موجودتان وغير محذوفتين وفي المركز نفسه؛ يمنع الربط بالنفس. زوج واحد بترتيب الأصغر/الأكبر؛ الإزالة منطقية وإعادة الربط تستعيد الصف نفسه وبيانات نقله.
- إضافة رابط تجعل «تعيش مع عائلة أخرى» صحيحة للطرفين. فك الرابط يعيد حسابها من الروابط المتبقية؛ لا تصبح خاطئة ما دام رابط آخر قائماً. يمكن ضبطها يدوياً على true دون تسمية عائلة، كما يسمح المخطط والتاريخ القديم؛ لا يمكن ضبطها false قبل فك الروابط القائمة.
- كل كتابة وتدقيقها داخل معاملة واحدة. تغييرات العلم تقفل العائلة قبل صف العلم؛ السكن يقفل العائلتين بترتيب المعرّف ثم الرابط. فحوص وجود الروابط قراءات قفل حديثة لتجنب لقطة MySQL قديمة بعد انتظار عملية متزامنة. فشل التدقيق يتراجع عن الملف/العلم/الحدث/الرابط والحالتين معاً.
- لا حذف نهائي للعائلات ولا تغيير للعضويات أو التمويل أو الاستبيانات ضمن T07؛ تملكها الوحدات المحددة في اللوحة. لا تغيير للنماذج والمخطط المولّدين.

## T11 — تمويل العائلات وتفعيلها

- الملكية: `app/Services/Funding/FamilyFunding.php` و`app/Livewire/Funding/Panel.php` و`resources/views/livewire/funding` و`lang/{ar,en}/funding.php` و`tests/Feature/FamilyFundingTest.php`. لا مسار جديد؛ المكوّن يُضمَّن في ملف العائلة (T08): `<livewire:funding.panel :center-id :family-id />`، ويطلق الحدث `funding-changed` بعد كل تغيير.
- الصلاحيات عبر `FamilyAccess` من T07: `families.view` للعرض و`families.manage` للتفعيل والإيقاف، في مركز العائلة؛ عائلة من مركز آخر 404.
- `overview($actor, $center, $family)` يعيد `active` و`history` و`options` و`can_manage`. لكل صف `activated_source` و`first_received_source`: `derived` للصفوف المنقولة (التاريخ مستنتج من أول توزيع مستلم) و`stored` للجديدة. لا يُستنتج تاريخ إيقاف للقديم غير المسجل.
- `activate($actor, $center, $family, $link, $date, $switch = false)`: الرابط فعّال وجهته وبرنامجه فعّالان وفي مركز العائلة. العائلة فعّالة في رابط واحد: إن كانت فعّالة في آخر يُرفض بالمفتاح `conflict` مع اسم البرنامج والجهة الحاليين؛ مع `$switch` يُنهى الحالي في تاريخ التفعيل نفسه ويُنشأ الجديد في معاملة واحدة. الواجهة لا ترسل `$switch` إلا بعد أن يسمّي الخادم التمويل الحالي.
- كل تفعيل صف جديد (`activated_on` ← `deactivated_on`)؛ لا يُعاد تفعيل صف منتهٍ ولا تُعدّل فترات قديمة. التواريخ يدخلها الموظف: لا مستقبل ولا قبل 2000، والإيقاف ليس قبل التفعيل.
- الحماية على مستويين: قفل صف العائلة وصف التمويل الحالي، ثم العمود الفريد `active_guard`؛ تعارض متزامن يُرجع المفتاح `concurrent`.
- `deactivate($actor, $center, $enrollment, $date)` يُنهي التمويل الفعّال فقط. التدقيق: `funding.activated` و`funding.deactivated`.
- لـ T17/T18: `noteReceipt($center, $family, $link, $date)` داخل معاملة الاستلام يخزّن أول تاريخ استلام مرة واحدة على التمويل الفعّال، ولا يكتب فوق التواريخ المنقولة.
- يتكامل مع T09: الجهة أو الرابط لا يُعطّلان ما دامت عائلات فعّالة عليهما؛ بعد النقل هنا يصبح تعطيل الرابط القديم ممكناً.

## T08 — شاشات العائلات

- الملكية: `app/Livewire/Families/{Index,Editor,Profile}.php` و`app/Services/FamilyScreens/Workspace.php` و`app/Tables/FamiliesTable.php` و`resources/views/livewire/families` و`resources/js/family-map.js` و`lang/{ar,en}/family-ui.php` و`tests/Feature/FamilyScreensTest.php`. في الملفات المشتركة: أربعة مسارات `families.index/create/edit/show` في `routes/web.php`، وسطر `FamiliesTable` في `TableRegistry::LISTS`، ومدخل `family-map.js` في `vite.config.js`، و`leaflet` 1.9.4 في `package.json`.
- المسارات: `/{locale}/families` و`/families/create` و`/families/{center}/{family}/edit` و`/families/{center}/{family}`. المركز والعائلة مقفلان في المكوّن (`#[Locked]`)، وكل قراءة وكتابة تمر عبر `FamilyAccess`/`FamilyProfile` من T07؛ عائلة من مركز آخر 404.
- القائمة جدول T06 بالمفتاح `families`: بحث عربي مطوي، فلاتر في الرابط، وأعمدة الهاتف تحتاج `contacts.view` للعرض والبحث والتصدير.
- المحرر تعديل جزئي: يرسل الحقول المتغيرة فقط، فيحفظ القيم القديمة والاختيارات المعطلة كما هي، ويُسقط حقلي الهاتف لمن لا يملك `contacts.view`. الإحداثيات تُدخل يدوياً أو بالنقر على خريطة Leaflet (عنصر `<family-map>`)، وتُتحقق في الخادم.
- الملف: تبويبات `Workspace::TABS` كل منها بصلاحيته (`people.view` و`visits.view` و`distributions.view` و`complaints.view` وغيرها)؛ لا تُرسل أرقام وطنية. الأعلام والتاريخ والسكن المشترك عبر خدمات T07، وتبويب التمويل يضمّن `funding.panel` من T11.

## T10 — الأفراد

- الملكية: `app/Services/People/{PeopleAccess,PersonLabels,MemberCounts,PersonData,PersonService,PersonProfile,PeopleTable}.php` و`app/Livewire/People/{Index,Editor,Profile}.php` و`resources/views/livewire/people` و`lang/{ar,en}/people.php` و`tests/Feature/PeopleTest.php`. في الملفات المشتركة: أربعة مسارات `people.index/create/edit/show` في `routes/web.php`، وسطر `PeopleTable` في `TableRegistry::LISTS`، وسطر واحد في `resources/css/modules/motion.css` (انظر الحدود).
- المسارات: `/{locale}/people` و`/people/create/{family?}` و`/people/{center}/{person}/edit` و`/people/{center}/{person}`. مركز بلا أي صلاحية للحساب أو فرد مؤرشف = 404؛ نقص الصلاحية في مركز الحساب نفسه = 403.
- الكتابة عبر `PersonService` فقط، كل عملية في معاملة واحدة تقفل العائلات (بترتيب المعرّف) ثم الفرد:
  - `create($actor, $center, $familyId, $input)`: فرد وعضوية وحالة (إلزامية) وحالة اجتماعية وتعليم؛ لقطة عدد الأفراد؛ تدقيق `people.created`.
  - `update(...)`: جزئي حسب القسم؛ تغيير الحالة أو الحالة الاجتماعية يضيف صفاً في التاريخ ولا يكتب فوق القديم؛ حفظ بلا تغيير لا يكتب تدقيقاً. اختيار مستلم ينقل الدور من المستلم السابق (والقاعدة تمنع اثنين عبر `receiver_guard`).
  - `move($actor, $center, $personId, $toFamilyId, ['person_status_id','relation_id'])`: تنتهي العضوية القديمة (`left_on` اليوم) وتُغلق حالتها، وتُستعاد عضوية سابقة في العائلة الهدف أو تُنشأ، وحالة جديدة بملاحظة «نُقل من العائلة X» (بالعربية دائماً لأنها بيانات). لقطة للعائلتين؛ تدقيق `people.moved`.
  - `delete(...)`: يحتاج `families.delete`؛ أرشفة لا حذف، مع العضويات الحالية ولقطات العدد؛ تدقيق `people.deleted`.
- القراءة: `PersonProfile::show()` (الرقم الوطني فارغ بلا `contacts.view`)، و`lookups()` (القيم الفعالة مع ما يستخدمه الفرد حالياً)، و`members($actor, $center, $familyId)` لتبويب أفراد العائلة في T08. `MemberCounts::count($familyId)` يعيد الأفراد والمستفيدين.
- التسميات: حالة «N/A» القديمة تظهر «رب الأسرة» (قاعدة النسخة المكتبية v1.4.38)؛ درجات الإعاقة خفيفة/متوسطة/شديدة/كاملة مع وصف الحركية والبصرية والسمعية، والسرطان «ما زالت تتلقى العلاج / متعافية» حسب قائمة تعديلات المالك. `PersonLabels` هو المصدر الوحيد لها.
- العمل والصحة من جداول الزيارات (`person_work_records` و`person_visit_diseases`)، يكتبها T13 ويعرضها T10 للقراءة فقط.
- القائمة جدول T06 بالمفتاح `people`؛ عمود الرقم الوطني يحتاج `contacts.view`، والبحث برقم مطابق يجد رقم السجل.

## T14 — أرشيف العلامات والأوزان

- الملكية: `app/Services/LegacyScoring/{ScoreArchive,ScoreLayout}.php` و`app/Livewire/LegacyScoring/{VisitScore,Rules}.php` و`resources/views/livewire/legacy-scoring` و`lang/{ar,en}/legacy-scoring.php` و`tests/Feature/LegacyScoringTest.php`، وحارس القراءة فقط في `app/Models/{LegacyFamilyScore,LegacyScoringRule}.php` (معلّمان `@handwritten` فلا يكتب المولّد فوقهما). في الملفات المشتركة: مساران `legacy-scores.rules` و`legacy-scores.show` في `routes/web.php`.
- للقراءة فقط بقرار المالك (2026-12-08: لا تقييم في النظام الجديد). لا توجد دالة كتابة أو حساب؛ `ReadOnlyArchive` و`ReadOnlyArchiveBuilder` يمنعان الحفظ والحذف الفردي والصامت والجماعي والزيادة والنقصان عبر نماذج Eloquent، مع إبقاء نطاق المركز الموروث. النقل يكتب صراحةً عبر `DB::table` فلا يتأثر؛ الحارس ليس صلاحية قاعدة بيانات تمنع كود النقل.
- `ScoreArchive::visit($actor, $center, $visitId)`: علامات زيارة منقولة أو `null` لكل زيارة جديدة. يحتاج `visits.view`؛ مركز بلا صلاحية أو زيارة مفقودة أو مؤرشفة = 404. يعيد `final_mark` كما خُزّن، وأقسام `ScoreLayout::SECTIONS` بترتيب المكتبي (القيمة والعلامة لكل بند، مع المجاميع)، وكل عمود من صف `tmarks` يظهر مرة واحدة بقيمته كما هي؛ عمود لا يعرفه التخطيط يظهر باسمه تحت «أعمدة أخرى».
- `ScoreArchive::rules($actor)`: جداول الأوزان مجمّعة حسب الجدول المكتبي، القيم كما هي (`mark` و`range_min/max` و`members_count`) واسم الخيار من الصف الأصلي. يكفي `visits.view` في أي مركز لأن الأوزان عامة.
- لـ T13: في شاشة الزيارة `<livewire:legacy-scoring.visit-score :center="$center" :visit="$visit" embedded />`؛ لا يعرض شيئاً لزيارة بلا علامات. وكصفحة مستقلة: `/{locale}/legacy-scores/{center}/{visit}` و`/{locale}/legacy-scores/rules`.

## T13 — الزيارات (المرحلة 1: سجل الزيارة)

- الملكية: `app/Services/Visits` و`app/Livewire/Visits` و`app/Tables/VisitsTable.php` و`resources/views/livewire/visits` و`lang/{ar,en}/visits.php` و`tests/Feature/VisitsTest.php`. المراحل التالية (استبيان العائلة ثم الفرد) تضاف إلى المجلدات نفسها.
- `VisitService`: `find` و`profile` و`lookups` و`form` و`save($actor, $center, ?$id, $input)` و`delete`. الحالات `scheduled|done|cancelled|cancelled_final`، وجولات M&E الجديدة 0..3 والاسم `M&E - n` يُشتق منها.
- قواعد المكتبي: تاريخ الجدولة إلزامي؛ لا تاريخ زيارة إلا لـ«تمت»؛ الإلغاء يحتاج سبباً؛ «تمت» تحتاج تاريخ زيارة لا يسبق الجدولة ولا يتجاوز اليوم. جديد: لا جولتي M&E بالرقم نفسه لعائلة واحدة.
- الصلاحيات في مركز الزيارة: `visits.view` للقراءة، `visits.manage` للجدولة والتعديل (ومنها دور monitoring)، `visits.delete` للحذف المنطقي. كل كتابة في `account_audit_events` (`subject_type = visits`).
- المتطوعون `visit_visitors` (المكانان 1 و2 = «مدخل البيانات 1/2») والروابط `visit_links` (1..3): التغيير يخفي الصف القديم ولا يحذفه، والمتطوع المحذوف يعود بصفه نفسه لأن (visit, visitor) فريد.
- المسارات: `visits.index` و`visits.create/{center}/{family}` و`visits.edit` و`visits.show`. ملف العائلة: تبويب الزيارات يربط كل زيارة بصفحتها وزر «إضافة زيارة»، والتبويب صار في العنوان `?tab=visits`.
- صفحة الزيارة تضم زر المرفقات (T12) وأرشيف العلامات من T14 (`legacy-scoring.visit-score`) إن وُجد.

- تحديث تكامل 2026-12-09: مكوّن الأرشيف مضمن مباشرةً في تبويب التفاصيل دون شرط وجود الصنف؛ يخفي نفسه حين لا علامات، ويتيح رابط الأوزان حين توجد. التحقق يشمل العائلة غير المؤرشفة ومركزها ومطابقة `family_id` في سجل العلامات، وإعادة قراءة صلاحيات الحساب عند كل استدعاء.

## T13 — الزيارات (المرحلة 2: استبيان العائلة)

**الملكية:** `app/Services/Visits/FamilySurvey.php`، `app/Livewire/Visits/FamilySurveyForm.php`، `resources/views/livewire/visits/family-survey.blade.php` و`survey/*`، `lang/{ar,en}/survey.php`، `database/seeders/VisitSurveyListsSeeder.php`، `tests/Feature/FamilySurveyTest.php`.

- **الموضع:** تبويب «استبيان العائلة» في صفحة الزيارة (`?tab=family`)؛ يظهر لزيارات M&E ولأي زيارة لها إجابات قديمة.
- **الترتيب:** ترتيب المكتبي: الوضع المعيشي، الأجهزة (قديم)، الحالة الفنية (قديم)، الأثاث، الإضاءة، الممتلكات، المصاريف (قديم)، الدخل الثابت، المساعدات، الملاحظات.
- **الكتابة:** تعبئة الاستبيان لزيارة M&E «تمت» فقط وبصلاحية `visits.manage`؛ غير ذلك للقراءة.
- **الجداول:** `visit_households` (صف لكل زيارة)، و`visit_aids`/`visit_expenses` بخانات ثابتة لكل سؤال (السياق + نوع القائمة عبر `lookup_legacy_map`، وبدل الطاقة الشمسية بالاسم)، و`visit_assets` و`visit_vehicles` و`visit_incomes`.
- **الحفظ:** معاملة واحدة، لا يكتب إلا ما تغيّر، الحذف ناعم، تدقيق `visits.family_survey_saved` بالتغييرات. إجابة «لا» تمسح أسئلتها التابعة؛ «لا» مع صفوف ممتلكات/سيارات/دخل خطأ تحقق.
- **الأسئلة المُزالة** (النزوح، البطارية القديمة، الكهرباء، بيع الأثاث، المدخرات، الطعام، المصاريف المنزلية، مساعدات العائلة القديمة، الأجهزة، الحالة الفنية، خسارة الحرب): لا تُسأل ولا تُنسخ ولا تُمس عند الحفظ، وتُعرض للقراءة حيث لها إجابة.
- **الجديد في v5:** بطارية LED وبطارية ليثيوم، عدد العاملين (مقترح من سجلات العمل مع زر «استخدام»)، حالة الملك وسنة البيع (إلزامية عند «تم البيع»).
- **نسخ السابقة:** عندما لا إجابات للزيارة، زر لنسخ آخر زيارة سابقة للعائلة لها استبيان كقيم مبدئية (دون معرّفات الصفوف)؛ تُعلَّم الحقول المغيّرة بـ«تغيّر»، ويُحفظ `copied_from_visit_id` مع أول حفظ.
- **المسودة:** كل تعديل يُحفظ مسودة باسم الحساب على الخادم (Cache، 7 أيام) وتُستعاد عند العودة مع زر «تجاهل المسودة»؛ تُمسح بعد الحفظ.
- **القوائم:** `VisitSurveyListsSeeder` يملأ قوائم الاستبيان الفارغة بأسماء المكتبي ومعرّفاته في `lookup_legacy_map` (أسماء قوائم فقط، دون بيانات عائلات)؛ لا يمس قائمة فيها صفوف.

## T13 — الزيارات (المرحلة 3: استبيان الفرد وإغلاق التاسك)

- الملكية: `PersonSurvey` و`SurveyValues` في `app/Services/Visits`، و`PersonSurveyForm` في `app/Livewire/Visits`، و`person-survey.blade.php` و`survey/{person-grid,slot}.blade.php`، و`tests/Feature/PersonSurveyTest.php`؛ يوسّع ترجمة الاستبيان وبذر قوائمه.
- الموضع: تبويب «استبيانات الأفراد» (`?tab=people&person=ID`)؛ لكل فرد نموذج مستقل، مع أفراد العائلة الحاليين ومن له إجابات محفوظة في الزيارة. اختيار الفرد محمي من تعديل خصائص العميل المباشر.
- ترتيب المكتبي: الصحة والأمراض، العمل ومصاريف كل عمل، المشاريع الصغيرة ومساعداتها، بدل العسكرية، التعليم، الحاجات المجتمعية، الملاحظات. `extra_note` القديم للقراءة فقط ولا يُنسخ أو يُعدّل.
- الجداول: `person_visit_records` و`person_visit_diseases` و`person_work_records` و`person_microproject_records` و`person_visit_needs`، ومصاريف ومساعدات الفرد/العمل/المشروع في سياقاتها وروابطها المعتمدة.
- الصلاحيات: القراءة بـ`visits.view`؛ الكتابة بـ`visits.manage` لزيارة M&E منجزة فقط. معاملة واحدة تشمل التدقيق `visits.person_survey_saved`؛ حذف الصف يخفي مصاريفه ومساعداته المرتبطة. لا كتابة عند عدم التغيير، وحتى الإجابات التي تقتصر على مصروف لها سجل تاريخي قابل للنسخ.
- النسخ والمسودة: آخر زيارة سابقة للفرد ضمن المركز، مع ترتيب معرّف الزيارة عند تعادل اليوم؛ تُنسخ القيم دون معرّفات الصفوف أو الأسئلة المتقاعدة. المسودة لكل حساب/مركز/زيارة/فرد لمدة 7 أيام، وتتزامن النصوص عند مغادرة الحقل بـ`wire:model.live.blur` وفق Livewire 4.
- التحقق: أرقام وقوائم ودرجة المرض والسنة، منع تكرار معرّف الصف أو استخدام صف فرد آخر، وعدم اقتطاع النص الطويل بصمت. المقارنة الرقمية دقيقة دون تحويل المبالغ إلى float؛ القيم القديمة غير المفعلة تُحفظ إذا لم تتغير.
- التكامل: سجلات العمل والصحة متاحة لملف الفرد T10، وعدد العاملين المقترح في استبيان الأسرة يستعمل سجلات العمل المحفوظة. لا تغيير للمخطط ولا اعتماد إلزامي على كود T14 المحلي.

## T15 — إعداد التوزيعات والسلالم

- تحسين المسار 2026-12-10: إعداد التوزيعة في مساحة الصفحة، بالترتيب: البيانات الأساسية ثم الجهات المشاركة والمواعيد ثم قوائم كل جهة. حفظ الإعداد لا ينشئ قائمة ولا يعتمدها؛ توليد القوائم واعتمادها والاستلام تبقى في خدمات T16/T17 الحالية.
- «قوائم التوزيع» مدخل مستقل لكل قائمة جهة ضمن توزيعة، مع مرشحات الجهة والتوزيعة والسنة والحالة. روابط الجهات والقوائم والتوزيعات تحفظ مركز السجل؛ كل قراءة تعيد فحص `distributions.view` وعزل المركز، ولا تُحسب مبالغ مالية جديدة في الدليل.

- الملكية: `app/Services/Distributions/Setup/{DistributionSetup,PayoutScales}.php` و`app/Livewire/Distributions/Setup/{Index,Scales}.php` و`resources/views/livewire/distributions/setup` و`lang/{ar,en}/distributions.php` و`tests/Feature/DistributionSetupTest.php`.
- المسارات: `/{locale}/distributions` (`distributions.index`) و`/{locale}/distributions/scales` (`distributions.scales`)، وبند «سلالم الصرف» في `Navigation`. الصلاحيات `distributions.view` للعرض و`distributions.manage` للكتابة، تُعاد في كل استدعاء للخدمة؛ سجل من مركز آخر يجاب بـ 404.
- التوزيعة: الاسم إلزامي وفريد ضمن المركز (حتى بين المحذوفة، كما في الفهرس الفريد)، النوع `cash` أو `in_kind`، البرنامج اختياري وفعّال، التاريخ بين 2000 و2100. **فصل النقد عن العيني (v5):** النقدي يتطلب سلّماً من مركزه وله سعر صرف اختياري ولا أصناف؛ العيني له صنف واحد على الأقل (اسم حتى 150، وحدة حتى 40، كمية موجبة بخانتين، الأساس `per_family` أو `per_member`، بلا تكرار الاسم) ولا سلّم ولا سعر صرف.
- **التثبيت:** حين تبدأ قوائم الصرف (أي `payout_list_items`) أو يُعتمد أو يُستلم شيء لجهة أو يُسجل `admin_cost`/`received_amount` يُرفض تغيير النوع والبرنامج والسلّم وسعر الصرف والأصناف؛ يبقى الاسم والتاريخ والملاحظات والمواعيد. `DistributionSetup::isLocked($id)` متاحة لـ T16/T17.
- الجهات: تُضاف رابط جهة-برنامج (`partner_programs`) فعّال لجهة فعّالة من المركز نفسه، وبرنامج التوزيعة إن وُجد؛ إعادة إضافة جهة أُزيلت تعيد الصف نفسه. لا تُزال جهة لها قائمة أو اعتماد أو مبالغ. المواعيد (`distribution_slots`) تاريخ و/أو نص وقت، متعددة لكل جهة.
- الحذف منطقي فقط، ولتوزيعة لم تبدأ قوائمها ولا مرفقات لها (مع جهاتها وأصنافها ومواعيدها). السلّم: درجات (عدد أفراد ← مبلغ) فريدة، سلّم افتراضي واحد في المركز، لا يُحذف سلّم مستخدم أو افتراضي؛ `PayoutScales::amountFor($scale, $members)` تعيد مبلغ الدرجة أو آخر درجة لمن يتجاوزها، وNULL لما دون أول درجة (لـ T16).
- مدقق: `distributions.created/updated/deleted/partner_added/partner_removed/slot_added/slot_updated/slot_removed` و`distributions.scale_created/updated/deleted`. زر المرفقات في صف التوزيعة وفي كل جهة (`:partner`) مربوط، فيُستكمل بذلك ربط التوزيع ضمن T12.

## T16 — توليد قوائم الصرف

- الملكية: `app/Services/Payouts/PayoutLists.php` و`lang/{ar,en}/payouts.php` و`tests/Feature/PayoutListsTest.php`. لا مسارات ولا شاشات؛ T17 تبني الشاشات على هذه الخدمة.
- الوحدة هي «قائمة جهة» (`distribution_partners.id`). كل استدعاء يعيد فحص الصلاحية في المركز: `distributions.view` للعرض، `distributions.manage` للتوليد والحذف من المسودة والمتأخرين، `payouts.approve` للاعتماد. توزيعة أو جهة من مركز آخر 404، وكل كتابة مدققة: `payouts.generated/removed/approved/late_added`.
- الأهلية: عائلة غير محذوفة لها تمويل فعّال (`family_enrollments`) على رابط الجهة نفسه. عدد الأفراد `MemberCounts::count()` الحالي. نقدي: المبلغ من `PayoutScales::amountFor` (آخر درجة لمن يتجاوزها). عيني: `items` JSON بكمية كل صنف مضروبة بعدد الأفراد إن كان الأساس per_member. عائلة بلا أفراد أو دون أول درجة تُتخطى وتُعاد في `skipped` (`no_members` و`no_step` و`already_listed`).
- `generate($actor,$center,$partnerId)`: يبني المسودة أو يحدّثها (يعيد تسعير الصفوف، ويسقط من لم يعد ممولاً أو مسعّراً، ويضيف المؤهلين الجدد) ويعيد `added/updated/removed/skipped`. يُكرَّر بأمان. يرفض توزيعة نقدية بلا سلّم له درجات أو عينية بلا أصناف (`not_ready`)، وقائمة معتمدة (`locked`).
- `approve(...)`: في معاملة واحدة يعيد تسعير صفوف المسودة الموجودة ولا يضيف أحداً، ثم يضبط `list_approved/at/by`. قائمة فارغة تُرفض (`rows`) ولا يتغير شيء. بعد الاعتماد لا تُعاد حسابات المبلغ أو العدد أو الأصناف مهما تغيّر السلّم أو التمويل.
- `addLate(...)`: بعد الاعتماد وقبل `receipt_approved`، لعائلة ممولة عبر الجهة وغير موجودة في أي قائمة من التوزيعة ولها سعر؛ تُسعَّر لحظتها وتُجمَّد.
- **عدم التكرار:** عائلة لا تدخل قائمة جديدة إن كانت في قائمة جهة أخرى من التوزيعة نفسها. صفوف الأرشيف المنقولة (`legacy_id`) لا تُلمس ولا تُحذف حتى لو تكررت، ولا تُحسب مسودة. يُقفل صف التوزيعة ثم الجهة قبل الفحص لمنع سباق جهتين.
- لـ T17/T18/T19: `overview()` تعيد `state` (`draft/approved/receipt_approved`) وعدد الصفوف والمجموع وعدد المؤهلين وما يسمح به الحساب. الاستلام لا يُكتب هنا، ولا `admin_cost` أو `received_amount`.

## T17 — شاشات قوائم الصرف والاستلام

- الملكية: `app/Services/Payouts/PayoutReceipts.php` و`app/Livewire/Payouts/Lists.php` و`app/Http/Controllers/PayoutPrintController.php` و`resources/views/{livewire/payouts/lists,payouts/print}.blade.php` و`tests/Feature/PayoutReceiptsTest.php`، وإضافات في `lang/{ar,en}/payouts.php`. في الملفات المشتركة: مساران في `routes/web.php`، وزر «قائمة الصرف» لكل جهة في درج التوزيعة (T15)، وتفاصيل الاستلام في تبويب مساعدات العائلة (`Workspace` و`records.blade.php`).
- المسارات: `/{locale}/distributions/{center}/{partner}` (`payouts.show`، `partner` = `distribution_partners.id`) و`/…/print` (`payouts.print`). المركز والجهة مقفلان في المكوّن؛ التعارض 403/404 من الخدمة.
- **عقد الاستلام الواحد (لـ T18/T19):** `PayoutReceipts::receive($actor,$center,$partnerId,$familyId,['method'=>'manual'|'signature','reason'=>?,'date'=>?,'signature_path'=>?])` بصلاحية `payouts.receive`. اليدوي يتطلب سبباً (3–255 حرفاً)؛ التوقيع يتطلب مسار PNG. التاريخ اختياري (اليوم)، لا مستقبل ولا قبل 2000. القائمة معتمدة ولم يُعتمد استلامها، والعائلة مرة واحدة. تُكتب `is_received/received_at/received_by/receipt_method` وتُستدعى `FamilyFunding::noteReceipt` في المعاملة نفسها. لا تراجع عن الاستلام.
- `approveReceipt(...)` بصلاحية `payouts.approve`: مرة واحدة بعد اعتماد القائمة؛ بعدها لا استلام ولا متأخرون. لا يشترط استلام الجميع.
- القراءة: `header()` (التوزيعة والجهة والبرنامج وشعاره والعدّادات والمواعيد وما يسمح به الحساب) و`page()` بحث برمز العائلة وحالة الاستلام، 50 في الصفحة، و`all()` للطباعة. صفوف الأرشيف تُعرض بوسم «سجل قديم» ولا تُحذف من الشاشة.
- الشاشة: توليد/تحديث المسودة، اعتماد القائمة (تأكيد)، تأكيد استلام يدوي في درج، إضافة متأخر، اعتماد الاستلام، وإزالة عائلة من المسودة. كل زر يظهر حسب الصلاحية والحالة والخدمة تعيد الفحص.
- طباعة A4: ترويسة باسم البرنامج وشعاره والجهة والتوزيعة والمواعيد، جدول بعمود توقيع يتكرر رأسه في كل صفحة، المجموع للنقدي، ومن أعدّها والتاريخ. كل طباعة مدققة `payouts.printed`. لا توقيع إلكتروني هنا (T18).

## T18 — التوقيع الإلكتروني

- الملكية: `app/Services/Signatures/PayoutSignatures.php` و`app/Http/Controllers/PayoutSignatureController.php` و`resources/js/signature-pad.js` (مدخل Vite جديد) و`tests/Feature/PayoutSignaturesTest.php`، وإضافات في `lang/{ar,en}/payouts.php`. في ملفات T17: درج الاستلام في `payouts/lists.blade.php` صار تبويبين (توقيع/يدوي) و`Lists::signWith()`، وخانة التوقيع في ورقة A4 تعرض الصورة. مسار جديد `payouts.signature`: `/{locale}/distributions/{center}/{partner}/signature/{family}`.
- `PayoutSignatures::sign($actor,$center,$partnerId,$familyId,$dataUrl,$signer='',$date=null)` بصلاحية `payouts.receive`: يقبل `data:image/png;base64,` فقط؛ الحجم ≤ 256 كيلوبايت، توقيع PNG حقيقي، أبعاد 100–1600 × 40–800، ولوح فارغ يُرفض عند توفر GD (والواجهة تمنعه دائماً). يُخزَّن في القرص الخاص `signatures/{center}/{partner}/{family}-{uuid}.png` ثم يُستدعى عقد الاستلام الواحد `PayoutReceipts::receive(method=signature)` داخل معاملة مع تدقيق `payouts.signed` (اسم الموقّع الاختياري ≤100 حرف). أي فشل (حالة القائمة، استلام سابق، عائلة غائبة) يحذف الملف ولا يسجل شيئاً. الاستلام يتصرف كاليدوي: التاريخ، الموظف، `first_received_on`.
- `image($actor,$center,$partnerId,$familyId)` بصلاحية `distributions.view` في مركز الصف، 404 لما ليس استلاماً بتوقيع، يخدم PNG مضمّناً بـ`Cache-Control: private, no-store` و`nosniff`، ويدقق `payouts.signature_viewed`.
- لا حذف للتوقيعات من التطبيق. لا تراجع عن الاستلام (قرار T17).
- تصحيح مرافق لـ T16/T17: تفاصيل التدقيق كانت تُمرَّر كمصفوفة مفاتيح فتُسقط صامتة؛ صارت تمر عبر `AccountAuditTrail::changes([], …)` فتُحفظ.

## T19 — الأرصدة والتدوير السنوي

- تحديث الواجهة المعتمد 2026-12-10: كشف الجهة يعرض في مساحة الصفحة بدلاً من درج جانبي، بملخص حسابي كامل وتبويبات للتوزيعات والتعديلات والإقفال. أرقام الملخص والمبالغ والتدوير مصدرها `PartnerBalances` نفسه؛ لا حساب مالي جديد في الواجهة.
- تحرير التوزيعة يتم في نموذج واحد ظاهر عند الطلب؛ الإلغاء يتخلص من المسودة، والحفظ يمر عبر `setFigures` بصلاحياته وعزل المركز الحاليين. السنة المقفلة تبقى للقراءة، وروابط `?partner=` وعام العرض محفوظة.

- الملكية: `app/Services/Budgets/PartnerBalances.php` و`app/Livewire/Balances/Index.php` و`resources/views/livewire/balances/index.blade.php` و`lang/{ar,en}/balances.php` و`tests/Feature/PartnerBalancesTest.php`. في الملفات المشتركة: مسار `balances.index` (`/{locale}/balances`)، وإزالة وسم «قيد التنفيذ» عن بند القائمة، وحارس السنة المقفلة في `PayoutReceipts::receive` (T17).
- المبدأ (المخطط v5 بلا جدول حركات): المتبقي لجهة في سنة = الافتتاحي + الوارد (`distribution_partners.received_amount`) + التعديلات (`partner_balance_adjustments`) − المسلَّم (مجموع مبالغ صفوف القوائم المستلمة للتوزيعات النقدية) − الإداريات (`admin_cost`). سنة التوزيعة من `distributed_on` (وإلا `created_at`). الافتتاحي = `carried_amount` من إقفال السنة السابقة. المبالغ بالسنتات (أعداد صحيحة) لمنع الانحراف. المتبقي بعد كل توزيعة (التدوير داخل السنة) يُعرض بترتيب التاريخ.
- الصلاحيات (تُفحص عند كل استدعاء في المركز): `balances.view` للقراءة (`year` و`overview` و`years`)، `distributions.manage` لإدخال الوارد والإداريات (`setFigures`)، و`balances.close_year` للتعديل اليدوي (`adjust`) والإقفال (`closeYear`).
- `adjust`: مبلغ موجب أو سالب غير صفري بخانتين عشريتين وسبب 3–255 حرفاً؛ تعديل مطابق (السنة والمبلغ والسبب) مرفوض كتكرار؛ سنة مقفلة مرفوضة.
- `closeYear($actor,$center,$partnerId,$year,$carry=null,$note=null)`: مرة واحدة لكل جهة وسنة (فهرس فريد + فحص)، ولا يُقفل سنة قبل إقفال كل سنة سابقة فيها نشاط، ولا سنة مستقبلية. `$carry` الفارغ ينقل كل المتبقي الموجب؛ لا يزيد عن المتبقي، والسالب لا يُنقل. تُحفظ `opening_balance` و`closing_balance` و`carried_amount` و`kept_amount` والموظف والوقت. لا فتح لسنة مقفلة؛ التصحيح بتعديل في السنة التالية.
- بعد الإقفال تُرفض في سنة الجهة: تعديل الوارد والإداريات والتعديلات وتسجيل استلام جديد (`PartnerBalances::isClosedFor`).
- تدقيق: `balances.figures_changed/adjusted/year_closed`. لا حذف لأي حركة.

## T20 — التقارير المالية وتصدير القوائم

- الملكية: `app/Services/Reports/Finance/{FinanceReport,PayoutExport}.php` و`app/Livewire/Reports/Finance/Index.php` و`app/Http/Controllers/FinanceExportController.php` و`resources/views/livewire/reports/finance/index.blade.php` و`lang/{ar,en}/finance.php` و`tests/Feature/FinanceReportTest.php`. في الملفات المشتركة: مساران `reports.finance` (`/{locale}/reports/finance`) و`reports.finance.export` (محدود بـ20 طلباً في الدقيقة)، وبند قائمة «التقارير المالية»، و`SpreadsheetWriter::streamWorkbook()` (جدول بأكثر من ورقة، أسماء أوراق فريدة ≤31 حرفاً).
- `FinanceReport::report($actor,$center,$by,$filters)` (`by` = `partner|program|year`؛ مرشحات `year` و`program` و`partner`): تقرأ **القوائم المعتمدة فقط**. لكل مجموعة: التوزيعات والقوائم والعائلات والمستلمين، **النقدي** (مقرَّر = مبالغ الصفوف المجمّدة، مسلَّم = الصفوف المستلمة، غير مسلَّم)، والوارد والإداريات (تُحسب مرة لكل قائمة لا لكل صف). **العيني** في جدول منفصل بكميات لكل صنف ووحدة ولا يدخل في أي مجموع مالي. صف المجموع = مجموع صفوف المجموعات. المبالغ بالسنتات.
- `reconcile($actor,$center,$year)`: تقارن مسلَّم ووارد وإداريات كل جهة بدفتر الأرصدة (T19) وتعيد الجهات المختلفة؛ الفروق المتوقعة فقط من قوائم غير معتمدة سُجّلت لها مبالغ (الدفتر يحسبها والتقرير لا).
- الصلاحية: `reports.view` و`balances.view` في المركز (المراقب والمشاهد 403)، مع فحص عند كل استدعاء.
- `PayoutExport::download($actor,$center,['distribution'=>id]|['year'=>y])`: ملف Excel بورقة لكل قائمة جهة معتمدة (اسم الجهة والبرنامج، وباسم التوزيعة أيضاً عند عدة توزيعات)، بأعمدة الصف نفسها في شاشة T17 مع تفاصيل الاستلام؛ للنقدي المبلغ وللعيني نص الأصناف. يتطلب `reports.export` و`distributions.view`؛ بلا قوائم 404؛ أكثر من 50,000 صف 422. تدقيق `exports.payouts` (مرفوض/فاشل/ناجح مع النطاق وعدد الأوراق والصفوف).

## T21 — معايير الأهلية

- الملكية: `app/Services/Eligibility/{EligibilityFields,EligibilityFacts,EligibilityEvaluator,CriteriaEditor}.php` و`app/Livewire/Criteria/Index.php` و`database/seeders/EligibilityCriteriaSeeder.php` و`lang/{ar,en}/eligibility.php`. مشترك: مسار `criteria.index` (`/{locale}/criteria`) وبذرة في `DatabaseSeeder`.
- `EligibilityEvaluator::evaluate($actor,$center,$familyIds,$year=null,$program=null)` تعيد لكل عائلة `eligible` و`criterion_id` و`criterion` (باللغة الحالية) و`visit_id` و`facts`؛ تحتاج `families.view` في المركز. `explain()` تعطي الشروط غير المتحققة والاستثناءات لكل معيار. `eligibleIds($actor,$centers)` لفلاتر القوائم (T22). `holds()` و`match()` دوال ثابتة نقية.
- المعيار يطابق إذا تحققت كل الشروط العادية ولم يتحقق أي استثناء؛ بلا شروط عادية لا يطابق أحداً؛ حقيقة مجهولة لا تحقق الشرط. السنة الافتراضية أحدث سنة فيها معيار مفعّل. أول معيار مطابق بترتيب `sort_order` يُذكر.
- الحقيقة تُقرأ من أحدث زيارة منجزة؛ رب الأسرة هو العضو بصلة «Head of family» وإلا المستلم.
- `CriteriaEditor` يتطلب `criteria.manage` (في أي مركز؛ المعايير عامة) ويدقق: الحقل والعامل والقيمة تُطبَّع وفق قالب الحقل؛ الحفظ يستبدل الشروط في معاملة واحدة؛ أحداث `criteria.created|updated|deleted`. قوالب الحقول جديدة تُضاف في `EligibilityFields` و`EligibilityFacts` وملفات `lang`.

## T22 — البحث الموحد

- الملكية: `app/Livewire/Search/Index.php` و`app/Tables/{PartnersTable,DistributionsTable}.php` و`resources/views/livewire/search/index.blade.php` و`lang/{ar,en}/search.php` و`tests/Feature/UnifiedSearchTest.php`. مشترك: مسار `search.index` (`/{locale}/search`)، سطران في `TableRegistry::LISTS`، ومرشح وعمود `eligibility` في `FamiliesTable`.
- كل تبويب = `TableDefinition` موجود؛ فحوص الصلاحية والمركز والتصدير كلها من `TableQuery`. التبويبات المتاحة هي القوائم التي يملك الحساب صلاحية قراءتها في مركز واحد على الأقل. إضافة نوع سجل جديد: تعريف قائمة وسطر في `Index::SCOPES` وترجمة التبويب.
- مرشح الأهلية يستعمل `EligibilityEvaluator::eligibleMap($actor,$centers)` على مراكز `families.view` للحساب؛ نتيجة التقييم إرشاد ولا تُحفظ.
- `SCOPES` و`allowed()` هما مصدر ظهور التبويب؛ الرابط `?scope=` غير المسموح يرجع إلى أول تبويب مسموح.

## T23 — الشكاوى

- الملكية: `app/Services/Complaints/{ComplaintService,ComplaintReport}.php` و`app/Tables/ComplaintsTable.php` و`app/Livewire/Complaints/{Index,Editor,Show,Report}.php` و`resources/views/livewire/complaints/` و`lang/{ar,en}/complaints.php` و`tests/Feature/ComplaintsTest.php`. مشترك: مسارات `complaints.index|report|create|show`، سطر في `TableRegistry::LISTS`، وزر «شكوى جديدة» وروابط الصفوف في تبويب شكاوى ملف العائلة.
- الصلاحيات في مركز الشكوى: القراءة `complaints.view`، كل تغيير `complaints.manage`، التقرير `complaints.view` و`reports.view`.
- `ComplaintService`: `create` (الحالة جديدة؛ `within_criteria` الافتراضي من `suggest()`، أي `not_studied` إن لم توجد معايير مفعّلة)، `update` (لا على المغلقة)، `transition` (جديدة←قيد الدراسة|مغلقة، قيد الدراسة←مغلقة، مغلقة←قيد الدراسة؛ الإغلاق بملاحظة وقرار مدروس، يسجل `resolved_at/by`، وإعادة الفتح بسبب وتمسحهما)، `addNote`، `assign` (حساب فعّال بصلاحية `complaints.manage` في المركز)، `updates`. كلها معاملة بصف مقفل وسطر في `complaint_updates` وحدث تدقيق `complaints.created|updated|status_changed|assigned|note_added`.
- سطور النظام في `complaint_updates.note` تبدأ بـ`sys:` (`created`، `status`، `within:<قيمة>`، `assigned:<اسم>`، `unassigned`) وتُترجم عند العرض.
- `ComplaintReport::report($actor,$center,$year)`: مجاميع الحالة وقرار الأهلية والشهر والمسؤول بحسب `received_on`؛ كل تفصيل يجمع إلى `total`.

## T24 — تقارير التشغيل

- الملكية: `app/Services/Reports/Operations/{OperationsReports,OperationsExport}.php` و`app/Livewire/Reports/Operations/Index.php` و`app/Http/Controllers/OperationsExportController.php` و`resources/views/livewire/reports/operations/` و`lang/{ar,en}/operations.php` و`tests/Feature/OperationsReportsTest.php`. مشترك: مساران `reports.index` (`/{locale}/reports`) و`reports.export` (`/{locale}/reports/export/{report}`، 20 طلباً في الدقيقة).
- الصلاحيات في المركز: `reports.view` لكل التقارير؛ الإنتاجية تضيف `audit.view`؛ التصدير يضيف `reports.export`. كل استدعاء يتحقق من جديد.
- `OperationsReports`: `ageGender($actor,$center,['scope'=>all|active,'program','distribution','partner'])` (أفراد فعّالون = بلا حالة أو حالة `is_active_member`، ولم يغادروا؛ العمر `max(سنة الآن − سنة الميلاد, 1)`)، `compare($actor,$center,$distribution,$partner?)` (السابق = أحدث توزيع بتاريخ أقدم)، `schedule($actor,$center,$year,$program?)` (أول موعد في `distribution_slots`)، `indicators($actor,$center,$year?)`، `productivity($actor,$center,$from,$to)` (حد أقصى 800 يوم).
- مؤشرات الزيارات والتوزيعات والشكاوى تُحسب للسنة المختارة (حسب تاريخ الزيارة/التوزيع/الاستلام)، والبقية آنية؛ النقد المسلَّم من صفوف القوائم المعتمدة المستلمة (بلا العيني).
- `OperationsExport::table()` يبني العناوين والصفوف نفسها للشاشة والملف؛ تقارير الشكاوى لدى T23 والمالية لدى T20.

## T25 — سجل الأحداث

- الملكية: `app/Services/Audit/AuditLog.php` و`app/Livewire/Audit/Index.php` و`app/Http/Controllers/AuditExportController.php` و`resources/views/livewire/audit/` و`lang/{ar,en}/audit.php` والمساران `admin.audit` و`admin.audit.export` (throttle 20/دقيقة).
- الصلاحيات: `audit.view` في المركز للقراءة؛ التصدير يضيف `reports.export`. كل استدعاء يتحقق من جديد.
- `AuditLog::page($actor,$center,$f)` و`rows()` بمرشحات `source` (`events`|`legacy`)، `from`، `to`، `module`، `outcome`، `account`، `q`. أحداث المركز + أحداث بلا مركز لحسابات لها صلاحية فيه. الأرشيف: `legacy_audit_log` للمركز، `module` هنا اسم الشاشة.
- `download()` يسجل `exports.audit`؛ تصدير الأرشيف بلا `sql_text`. القراءة فقط: لا تعديل ولا حذف.

## T26 — مكتبي والصفحات المجمعة

- الملكية: `app/Services/Desk/DeskCards.php` و`app/Tables/{ActiveFamiliesTable,AidHistoryTable}.php` (مسجلتان في `TableRegistry::LISTS` بمفتاحي `active_families` و`aid_history`) و`app/Livewire/Desk/{Active,AidHistory}.php` والمساران `families.active` و`families.aid` و`lang/{ar,en}/desk.php`.
- `DeskCards::for($actor,$center)`: بطاقات (مفتاح، عدد، مسار) تُعرض فقط عند وجود صلاحية فتح صفحتها؛ الاستعلامات مباشرة على الجداول مقيدة بالمركز.
- `ActiveFamiliesTable`: `family_enrollments` الفعّالة غير المحذوفة؛ أول مساعدة = `first_received_on` وإلا أقدم استلام عبر الربط نفسه؛ عمود المجموع بصلاحية `distributions.view`.
- `AidHistoryTable` (`distributions.view`): صفوف `payout_list_items` ذات `is_received`.

### توحيد قائمة العائلات — قرار المالك 2026-12-10

- واجهة الإدارة الوحيدة هي `Families/Index` و`FamiliesTable` على `/families`. المسار القديم `families.active` (`/families/active`) يفتح المكوّن نفسه بفلتر `active=yes` افتراضي، مع احترام مرشحات الرابط الصريحة؛ لم يعد له عنصر مستقل في القائمة الجانبية. تبقى بطاقة «مكتبي» والرابط القديم صالحين.
- صف واحد لكل عائلة: ربط يساري مع التسجيل الفعّال غير المحذوف فقط، بمساعدة قيد `active_guard`؛ لا تُربط فترات التمويل القديمة لتوليد صفوف مكررة. حقول التمويل الحالي تبقى فارغة للعائلة غير الفعّالة.
- حالة التفعيل ظاهرة، وأعمدة المستلم والبرنامج والجهة والتفعيل وشهره وأول وآخر مساعدة وعدد الاستلامات ومجموعها متاحة عبر «الأعمدة» والتصدير. تعريف أول مساعدة والاستلامات هو تعريف T26 نفسه عبر رابط التمويل الحالي؛ مجموع المستلم يحتاج `distributions.view` في كل مراكز القائمة.
- مرشحات `active` (الكل/نعم/لا)، `program`، `partner`، `month`، `aid` مضافة إلى مرشحات العائلات الموجودة. التفعيل هنا تمويل حالي، ولا يغيّر تعريف الأهلية أو أعلام المتابعة.
- مرشحات الاختيار والأعمدة والترتيب تقبل الحفظ في الرابط، ويظل نص البحث خارج الرابط. المساران يعيدان التحقق من صلاحية `families.view` وعزل المراكز.
- بقي تعريف `active_families` ومكوّنه القديم لتوافق المستهلكين والاختبارات ولقطات التصدير السابقة؛ لا يُستخدمان لعرض صفحة عامة ثانية.

## T28 — حصر النقل الكامل

- `SamplePlan($source, null)` = القاعدة كاملة بلا استبعاد.
- `UnifiedImporter::dryRun()` يعيد `imported` و`refused` (حسب الفئة مع أرقام الصفوف القديمة، دون قيم) و`converted`، ويلغي كل ما كتبه. `run()` لم يتغير سلوكه: يتوقف عند أول صف مرفوض.
- `f2f:transfer-inventory` يعمل محلياً فقط على قاعدة فارغة `f2f_m3_trial_<name>`.
- (مخطط v6) `payout_list_items.family_id` قد يكون NULL لصفوف المكتبي المؤرشفة فقط: من يقرأ قوائم الصرف يربط العائلات بـ`leftJoin` ولا يعرض إجراءً يحتاج عائلة. القوائم الجديدة تبقى بعائلة دائماً.
