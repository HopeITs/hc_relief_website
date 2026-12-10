# T27 — مصفوفة تغطية الشاشات والروابط

تاريخ المراجعة: 2026-12-10. هذه مصفوفة تتبع للكود والاختبارات؛ نتائج التشغيل والمتصفح النهائية تسجّل في `changelog.md` بعد اكتمال فحص T27. لا يثبت وجود المسار أو اختبار الوحدة التطابق الرقمي مع المكتبي؛ ذلك من T29/T30.

## المراجع وحدود المقارنة

- النطاق الملزم: [خطة إعادة البناء](../planning/rebuild-plan-2026-12.md)، خصوصاً §4 و§4ب وقرارات المالك، و[عقود الوحدات](module-contracts.md). ملف `F2F_Plan_updated (karam).md` مرجع تغطية إضافي، ولا يغيّر قرارات التقييم أو حالات الشكاوى أو أنواع التوزيع.
- جرد فعلي لقائمة المكتبي وملفاته من النسخة المحلية `D:/MyProjects/F2F_Application - V1.4.34 (mai)/F2F_Application/F2F_Application`: `Main_Form.Designer.cs`، `Main_Form.cs`، وملفات النوافذ المذكورة أدناه. هذه نسخة **1.4.34** وليست مرجع الإصدار المعتمد **1.4.38**؛ فروقات الإصدار تحتاج فحص T29 قبل إعلان المطابقة الكاملة.
- كل المسارات أدناه تسبقها `/{locale}` حيث `locale=ar|en`. `center` هو مركز السجل؛ `partner` في مسارات قوائم الصرف هو **معرّف `distribution_partners`**.
- «موجود» يعني أن المسار ومكوّنه ونقطة الوصول موجودة بالكود، مع اختبارات السلوك المشار إليها؛ لا يعني أن الاختبارات أُعيد تشغيلها عند كتابة هذا الملف.

## شاشات المكتبي الأساسية

| شاشة/قائمة المكتبي | الشاشة البديلة والمسار | نقطة الوصول والربط | دليل الاختبارات | التغطية |
|---|---|---|---|---|
| `Login_Form`، `Main_Form` | `/login`، `/`؛ `AuthController`، `HomeController` | الدخول ثم «مكتبي» والقائمة وبطاقاتها حسب الدور | `AuthTest`، `CenterAccessTest`، `DeskPagesTest` | موجود |
| `User_Form` | `/admin/accounts`؛ `Accounts/Index` | الإدارة ← الحسابات؛ إنشاء/تعديل/أدوار/تعطيل داخل الشاشة | `AccountsManagementTest` | موجود |
| مراكز الويب الجديدة | `/admin/centers`؛ `Accounts/Centers` | زر «المراكز» في شاشة الحسابات | `AccountsManagementTest` | موجود |
| `Categories_Form` و`Visitor_Form` | `/lookups`؛ `Lookups/Index` | الإدارة ← القوائم؛ الزوار وقوائم البرامج ضمن المحرر | `LookupEditorTest` | موجود؛ لا شاشة مكررة لكل قائمة |
| `Family_Form`: بيانات العائلة والأعلام والسكن | `/families`، `/families/create`، `/families/{center}/{family}`، `/families/{center}/{family}/edit` | قائمة العائلات ← الرمز ← الملف؛ أعلام وسجلها وروابط السكن وتبويبات الوحدات | `FamilyScreensTest`، `FamilyServicesTest`، `FamilyConsistencyTest` | موجود |
| `Family_Map` وShow Map | `/families/map`؛ `Families/Map` | القائمة ← خريطة العائلات؛ علامات جميع العائلات المخوّلة مع مرشحات القائمة | `FamilyMapTest` | استكمال ضمن T27؛ خريطة الملف المفرد وحدها لم تكن مكافئة |
| `Person_Form` و`Move_Person_Form` | `/people`، `/people/create/{family?}`، `/people/{center}/{person}`، `/people/{center}/{person}/edit` | قائمة الأفراد وملف العائلة ← الفرد؛ زر النقل في ملفه | `PeopleTest` | موجود؛ العمل والصحة يكتبان عبر استبيان الزيارة |
| `History_Form`: الحالات والزواج والعضويات | ملف الفرد، وملف العائلة | أقسام تاريخ الفرد وتبويب الأفراد وتاريخ الأعلام؛ لا مسار تاريخ عام يخلط الأقسام | `PeopleTest`، `FamilyScreensTest` | موجود |
| استبيان الأسرة/الفرد في `Family_Form`، `AddVisits_Form`، `Search_Visit` | `/visits`، `/visits/create/{center}/{family}`، `/visits/{center}/{visit}`، `/visits/{center}/{visit}/edit` | قائمة الزيارات وملف العائلة ← الزيارة ← تفاصيل/استبيان الأسرة/استبيان الفرد | `VisitsTest`، `FamilySurveyTest`، `PersonSurveyTest` | موجود؛ M&E والنسخ والمسودات والفريق والروابط والقصة |
| `Family_Marks_Form` و`MarksChart_Form` | `/legacy-scores/{center}/{visit}`، `/legacy-scores/rules`؛ أرشيف مضمّن بالزيارة | زيارة لها علامات قديمة ← الأرشيف ← الأوزان | `LegacyScoringTest` | عرض قديم للقراءة؛ الحساب والتعديل الجديدان مستبعدان بقرار المالك |
| `Partner_Form` | `/partners`؛ `Partners/Index` | التوزيعات والجهات ← الجهات والبرامج؛ محرر الجهة وروابط برامجها | `PartnersTest`، `FamilyFundingTest` | موجود؛ المانح/البرنامج يحرر عبر القوائم |
| `SegmentsGroup_Form` | `/distributions/scales`؛ `Distributions/Setup/Scales` | القائمة ← سلالم الصرف؛ وإعداد التوزيع ← السلّم | `DistributionSetupTest` | موجود |
| `Distribution_Form` و`Partner_Distribution_Form` و`Partner_Distribution_Edit_Form` و`Partner_Distribution_Date_Form` | `/distributions`؛ `Distributions/Setup/Index` | التوزيع ← تعديل ← الجهات والمواعيد والأصناف؛ كل جهة ← قائمة الصرف والمرفقات | `DistributionSetupTest`، `AttachmentLinksTest` | موجود؛ النوافذ المتصلة مدمجة في محرر واحد |
| `Signitaure_List_Form` و`Signitaure_List_Edit_Form` | `/distributions/{center}/{partner}`، `/distributions/{center}/{partner}/print` | جهة التوزيع ← قائمة الصرف ← توليد/اعتماد/استلام/متأخرون/طباعة | `PayoutListsTest`، `PayoutReceiptsTest` | موجود؛ المبالغ تجمّد عند الاعتماد |
| `Log_Form` | `/admin/audit`، `/admin/audit/export` | الإدارة ← سجل الأحداث ← جديد/قديم وفلاتر وتصدير | `AuditScreenTest` | موجود؛ الأرشيف للقراءة فقط |
| `News_Form`: Update History | لا صفحة منتج مقابلة حالياً؛ [سجل التنفيذ](changelog.md) توثيق للمشروع | المكتبي يعرض `Updates.rtf` محلياً؛ لا رابط داخل الويب | مؤجلة إلى T36 | قرار المالك 2026-12-10: إضافة «ما الجديد» وجولة تعريفية كمهمة في نهاية الخطة؛ لا تمنع إغلاق T27 |
| `FeedBack_Form`: Contact Us | لا نموذج مراسلة مقابل حالياً | المكتبي يرسل رسالة SMTP؛ لا تُنشأ خدمة إرسال أو جهة مستلمة ضمناً | مؤجلة إلى T35 | قرار المالك 2026-12-10: إضافة مراسلة الدعم كمهمة في نهاية الخطة؛ لا تمنع إغلاق T27 |

## التقارير والبحث والتصدير

| تقرير/وظيفة المكتبي | المسار ومعامل الشاشة | الوصول/المخرجات | دليل الاختبارات | الحالة |
|---|---|---|---|---|
| `Search_Form` للعائلات والأفراد والجهات والتوزيعات و`Search_Visit` | `/search?scope=…`؛ `families` أو `people` أو `partners` أو `distributions` أو `visits` | «البحث»؛ تبويب لكل نوع، مرشحات وأعمدة وبحث عربي؛ ملف السجل عند توفره | `UnifiedSearchTest`، `TableToolsTest` | موجود |
| التصدير العام للقوائم | `/exports/{list}` | أزرار Excel/CSV عبر لقطة تصدير خاصة؛ المفاتيح: `families`، `people`، `visits`، `partners`، `distributions`، `complaints`، `active_families`، `aid_history` | `TableToolsTest` واختبارات القوائم | موجود؛ يحتاج صلاحية التصدير |
| `Report_Form` و`Financial_Report` | `/reports/finance`؛ تجميع `partner` أو `program` أو `year` | القائمة ← التقارير المالية؛ نقدي/عيني، مراجعة المجاميع | `FinanceReportTest` | موجود؛ المقارنة الرقمية للمكتبي T29 |
| تصدير قوائم الصرف جماعياً | `/reports/finance/export?center=…&distribution=…` أو `year=…` | أزرار الشاشة المالية؛ Excel بورقة لكل قائمة جهة معتمدة | `FinanceReportTest` | موجود؛ هذا تصدير قوائم الصرف، لا ادعاء بأنه تصدير لكل جدول مالي |
| `Discrimination_Form` و`Member_AgeGender` | `/reports?report=age_gender` | التقارير ← الأفراد حسب العمر والجنس؛ جميع/فعّالة وبرنامج | `OperationsReportsTest` | موجود |
| `DistribtionAgeGender_Form` | `/reports?report=distribution_age_gender&distribution=…` | التقارير ← العمر والجنس لتوزيع؛ اختيار التوزيع/الجهة | `OperationsReportsTest` | موجود |
| `DistributionDiffer_Form` و`Compare_Distributions` | `/reports?report=compare&distribution=…` | التقارير ← مقارنة التوزيعات؛ الجديد/المستمر/المتوقف | `OperationsReportsTest` | موجود |
| `Schedule_Form` و`work_schedule` | `/reports?report=schedule&year=…` | التقارير ← جدول العمل؛ مصفوفة جهات وتوزيعات ومواعيد | `OperationsReportsTest` | موجود |
| `Statistics_Form` | `/reports?report=indicators&year=…` | التقارير ← المؤشرات؛ كتالوج الويب الحالي 24 مؤشراً | `OperationsReportsTest` | الرسوم تُستكمل في T27؛ لا تكافؤ مثبت مع 28 استعلاماً قديماً، انظر أدناه |
| `Users_Statistic_Form` | `/reports?report=productivity` | التقارير ← إنتاجية المستخدمين؛ يظهر لمن يملك `audit.view` | `OperationsReportsTest` | موجود |
| تصدير تقارير التشغيل | `/reports/export/{report}?format=xlsx&center=…`؛ أو `format=csv` | أزرار كل تقرير، مع مرشحاته نفسها؛ ستة مفاتيح التقارير أعلاه | `OperationsReportsTest` | موجود |
| `History_Form`: مساعدات العائلة و`Families_Report` | ملف العائلة `?tab=payouts`، `/families/aid-history` | ملف العائلة وبطاقة مستلمات الشهر في «مكتبي»؛ الاستلامات النقدية والعينية | `PayoutReceiptsTest`، `DeskPagesTest` | موجود؛ ربط الصف بقائمة الصرف يستكمل T27 |
| `Partner_Report` و`Partner_Distribution` | `/partners`، `/families/active`، `/reports/finance` ومرشحات البرنامج/الجهة | الجهات وروابطها، العائلات الممولة، توزيع الجهات والأرصدة | `PartnersTest`، `FamilyFundingTest`، `FinanceReportTest` | تغطية وظيفية موزعة؛ التطابق الدقيق لأعمدة ونتائج SQL يثبت في T29 |

## الإضافات المعتمدة في §4ب

| الإضافة | الشاشة/التكامل ونقطة الوصول | دليل الاختبارات | الحالة |
|---|---|---|---|
| البرامج وتمويل العائلة والتبديل الذري | `/lookups` ← البرامج؛ `/partners` ← ربط؛ ملف العائلة `?tab=funding` | `LookupEditorTest`، `FamilyFundingTest` | موجود |
| الأهلية ومعايير 2026 | `/criteria`، عمود وفلتر الأهلية في العائلات/البحث، الاقتراح في الشكوى | `EligibilityTest`، `UnifiedSearchTest`، `ComplaintsTest` | موجود؛ قوالب الحقول ثابتة والقيم قابلة للتحرير |
| الشكاوى والإسناد والمتابعة | `/complaints`، `/complaints/create/{center}/{family}`، `/complaints/{center}/{complaint}`؛ تبويب العائلة | `ComplaintsTest` | موجود |
| تقرير الشكاوى | `/complaints/report?year=…`؛ زر في قائمة الشكاوى | `ComplaintsTest` | موجود؛ حالات/أهلية/أشهر/مسؤولون |
| العائلات الفعالة وشهر التفعيل | `/families` بفلتر التفعيل وأعمدة التمويل؛ `/families/active` اسم بديل للشاشة نفسها مع فلتر فعّالة افتراضي؛ بطاقة «مكتبي» | `UnifiedFamiliesTest`، `DeskPagesTest` | واجهة موحّدة بقرار المالك 2026-12-10، دون تكرار عنصر القائمة |
| تاريخ المساعدات وأول مساعدة | `/families/aid-history` و`/families/active` وملف العائلة | `DeskPagesTest`، `FamilyFundingTest` | موجود؛ المستورد بلا عائلة يبقى ظاهراً في سجل المساعدات |
| العيني والتوقيع الرقمي | إعداد التوزيع ثم قائمة الصرف؛ صورة التوقيع `/distributions/{center}/{partner}/signature/{family}` | `PayoutListsTest`، `PayoutReceiptsTest`، `PayoutSignaturesTest` | موجود؛ ملف التوقيع خاص |
| الأرصدة والتدوير السنوي | `/balances`؛ القائمة ← أرصدة الجهات | `PartnerBalancesTest` | موجود؛ الوارد والمسلّم والإداريات وإقفال السنة |
| المرفقات لكل الأقسام والشعارات | `/attachments`؛ زر من العائلة/الفرد/الزيارة/الجهة/البرنامج/التوزيع وجهته/الشكوى؛ `/attachments/{attachment}` و`/logos/{owner}/{id}` | `AttachmentsTest`، `AttachmentLinksTest` | موجود؛ T12 أغلقت بفحص الصلاحيات والعزل والعدّادات |
| الأسئلة الجديدة والمتقاعدة والمرض والملكية | تبويبا استبيان الزيارة؛ القديم للقراءة، الجديد بالقالب الحالي | `FamilySurveyTest`، `PersonSurveyTest` | موجود؛ لا تُمحى القيم القديمة |

## ما استُبعد بقرار واضح

| وظيفة المكتبي | القرار والبديل |
|---|---|
| Backup/Restore من قائمة Data | §4: تُستبدل بنسخ الاستضافة وتجربة الاستعادة T33؛ ليست شاشة ويب ناقصة |
| حساب أو تعديل علامات/أوزان جديدة | قرار المالك 2026-12-08: لا تقييم جديد؛ الأوزان والعلامات القديمة أرشيف قراءة T14 |
| خلفيات سطح المكتب، نسخته، حالة الجهاز/Online، الجداول المؤقتة وإجراءات التصحيح | §2: لا تُنقل كجداول تشغيل؛ سلامة الأرشيف والنقل تخص T28/T30، لا واجهات لتشغيل SQL القديم |
| Kobo | §قرارات المالك: الإدخال يدوي؛ لا تكامل Kobo مطلوب حالياً |

## كتالوج الإحصاءات القديمة وحدّ T29

عُثر أثناء T27 على **28 دالة استعلام** في `MySQLQueryExecutor.cs` من النسخة المحلية 1.4.34، تستخدمها `Statistics_Form.cs`. هذا يصحح عبارة «غير متاحة» في تسليم T24 من حيث المصدر المحلي، لكنه لا يثبت تطابقها مع 1.4.38 أو مطابقة الأرقام. لا تُستكمل القائمة بإضافة أربعة أعداد عشوائية إلى مؤشرات الويب: طبيعة الاستعلامات القديمة توزيعات فئوية ومرشحات، وليست 28 عداداً مسطحاً.

| المجموعة | دوال المصدر القديم (رقم أول سطر) | ما يلزم T29 |
|---|---|---|
| الأسرة والعام (4) | `GetLivingWithFamilyData` (14)، `GetMemberInsideFamilyData` (46)، `GetFamilyInsideParishData` (84)، `GetData` (113) | تثبيت مرشحات آخر زيارة/البرنامج/الحالة وتعريف المقامات |
| الطاقة (7) | `GetHasAmperData` (295)، `GetHasSolarPowerData` (336)، `GetHasBatteryData` (377)، `GetHasElectricityData` (418)، `GetHasAmperAidData` (459)، `GetAidsourceAmperData` (500)، `GetAidsourcePowerData` (532) | بيانات قديمة وأسئلة متقاعدة؛ لا إسقاطها من تقارير الفترات القديمة |
| المساعدات (4) | `GetAidData` (565)، `GetAidnameCountData` (635)، `GetAidSourceCountData` (852)، `GetMemberInsideFamilyAidData` (973) | تمييز المساعدة القديمة عن استلام قائمة الصرف ومصدرها |
| خصائص الأفراد (4) | `GetPersonGenderData` (1102)، `GetPersonStateData` (1142)، `GetPersonStateTypeData` (1182)، `GetPersonAgeGenderData` (1239) | حالة العضو والعمر والجنس والمفقود من القيم |
| العمل والمشروعات (4) | `GetPersonWorkData` (1284)، `GetPersonWorkPositionData` (1335)، `GetPersonWorkNameData` (1388)، `GetPersonMPAidSourceData` (1432) | آخر سجل عمل ومصدر دعم المشروع ومقام النسب |
| الأمراض (3) | `GetPersonDiseaseCatData` (1478)، `GetPersonDiseaseNameData` (1553)، `GetPersonDiseaseAidData` (1596) | ترميز المرض وفئته ودعمه دون مضاعفة الشخص |
| الهجرة (2) | `GetPersonMigrateYearData` (1641)، `GetPersonMigrateCountryData` (1683) | التاريخ والحالة الحالية والبلد؛ تعريف ما يشمله التقرير |

## سجل نواقص التكامل المكتشفة في T27

| ID | النقص | الإجراء/الحالة |
|---|---|---|
| G01 | لا رابط من تبويب مساعدات العائلة إلى قائمة الصرف؛ اسم التوزيع نص فقط | إصلاح T27 مع اختبار التكامل |
| G02 | خريطة ملف عائلة واحدة لا تغطي Show Map لجميع العائلات | إضافة خريطة عائلات مخوّلة في T27 |
| G03 | المؤشرات كانت جداول فقط دون الرسوم المطلوبة | إضافة Chart.js في T27؛ الأرقام الحالية تبقى كما هي |
| G04 | الرئيسية كانت تحمل نص M2 «قيد البناء» | تصحيح إرشاد التنقل ضمن T27 |
| G05 | مؤشرات الويب 24 بديلة لا تمثل28 استعلاماً قديماً حرفياً | أُحيلت إلى T29 وقت فحص T27؛ أضيفت لاحقاً شاشة `/reports/statistics` بتعريفات مصححة وفحوص مرجعية، كما في [تسليم T29](t29-report-oracle.md). مؤشرات التشغيل المختصرة باقية وليست بديل تلك الشاشة |
| G06 | News/Contact Us لا واجهة منتج مقابلة | **مؤجل بقرار المالك 2026-12-10** إلى T35 (الدعم) وT36 (ما الجديد والجولة) في نهاية الخطة؛ لا يمنع إغلاق T27 |
| G07 | صفحة سجل الأحداث كانت تستخدم تخطيط Livewire الافتراضي غير المسجّل فترد بـ500 | تحديد التخطيط المعتمد صراحةً؛ فحص المسار الحقيقي باللغتين في `ModuleIntegrationTest` والمتصفح |
| G08 | أسماء الأفراد في تبويب أفراد العائلة لا تفتح ملفاتهم | إضافة رابط مخوّل إلى ملف الفرد واختبار الوجهة الفعلية |
| G09 | صفحتا العائلات والعائلات الفعّالة تكرران مسار العمل | قرار المالك 2026-12-10: وُحدت الواجهة وأضيفت أعمدة التمويل والمساعدات الاختيارية وفلتر الفعّالة/غير الفعّالة؛ المسار القديم يفتح المكوّن نفسه. `UnifiedFamiliesTest` يفحص الصفوف والمرشحات والتصدير والصلاحيات والتوافق |

اختبارات T27 المضافة وفحص المتصفح ونتيجة المجموعة المجمّعة تُدرج في سجل التنفيذ عند إتمامها؛ هذه المصفوفة لا تمنح اعتماد T29 أو T30 أو الإطلاق.
