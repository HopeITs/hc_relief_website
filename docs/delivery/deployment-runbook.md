# دليل النشر والتشغيل — بيئة غير إنتاجية (T33)

الحالة: **منشور على https://relief.hcsyria-apps.org منذ 2026-12-10 ببيانات حقيقية** (قرار المالك)، بعد [تجربة محلية](t33-rehearsal.md).

## ما على المضيف الآن

تفاصيل المضيف الفعلية لا تُكتب هنا لأن المستودع عام؛ هي محفوظة خارج git في `storage/app/private/ops-host-notes.md`.

- **هذا موقع فيه بيانات حقيقية:** لا `db:seed` ولا `migrate:fresh` عليه.
- أي إعادة تحميل من المكتبي تمحو ما أُدخل على الموقع.

ما يلي هو الدليل العام؛ حيث يذكر `f2f.hcsyria-apps.org` أو بيانات مصطنعة فالواقع ما في الجدول أعلاه.

## 0. ما يجب أن يقدمه المالك

| # | المطلوب | ملاحظة |
|---|---|---|
| 1 | تأكيد المضيف | المقترح: SureSupport نفسه الذي يستضيف Micro Projects |
| 2 | تأكيد النطاق الفرعي | المقترح `f2f.hcsyria-apps.org`، غير مؤكد؛ تغطيه شهادة `*.hcsyria-apps.org` |
| 3 | الوصول | دخول لوحة التحكم، وSSH بمفتاح (*Security → SSH Access*) أو Web SSH Terminal، ومن ينفّذ |
| 4 | قاعدة ومستخدم MySQL 8 | قاعدة التشغيل، وقاعدة ثانية فارغة للاستعادة والتراجع؛ للمستخدم صلاحية على القاعدتين. كلمة المرور يكتبها المالك في `.env` ولا تُرسل في المحادثة |
| 5 | وصول المضيف إلى المستودع | `https://github.com/HopeITs/hc_relief_website.git` فرع `rebuild` (رمز قراءة أو deploy key) |
| 6 | قفل المعاينة | كلمة مرور على النطاق الفرعي من اللوحة (*Security → Protection → Password protection*) |
| 7 | كلمة مرور حسابات التجربة | قوية، تُكتب في `.env` على المضيف فقط |
| 8 | مكان النسخ خارج المضيف | أين تُنسخ النسخ الاحتياطية، ومدة الاحتفاظ، ومن يستلم مفتاح التشفير |

قبل أي بيانات حقيقية (T34) يلزم قرار منفصل؛ هذه البيئة ببيانات مصطنعة فقط.

## 1. المتطلبات

| البند | المطلوب |
|---|---|
| PHP | 8.3 أو أحدث، للويب ولسطر الأوامر |
| امتدادات PHP | `pdo_mysql`، `mbstring`، `fileinfo`، `zip`، `dom`، `xmlreader`، `iconv`، `openssl`، `filter`، `session`، `tokenizer`. لا يلزم `gd` ولا `intl` |
| حدود الرفع | `upload_max_filesize` و`post_max_size` لا يقلان عن 12M (حد المرفق 10 MB) |
| قاعدة البيانات | MySQL 8.4 (المضيف) أو MariaDB 11.x (محلياً)، `utf8mb4` / `utf8mb4_unicode_ci` |
| أدوات | `git`، Composer 2، Node 22، `bash`، `tar`، `gzip`، `sha256sum`، وعميلا `mysql` و`mysqldump` **من إصدار 8** |
| الويب | Apache مع `mod_rewrite`، جذر الموقع مجلد `public` فقط، وHTTPS إلزامي |

الطابور والجدولة: **لا يحتاج الكود أياً منهما** (لا وظائف `ShouldQueue` ولا `Schedule::`). البريد الصادر لازم لـ«نسيت كلمة المرور» وحدها: دون `MAIL_*` صالحة تعرض الصفحة أن الإرسال غير مفعّل. `QUEUE_CONNECTION=sync`، ولا cron سوى النسخ الاحتياطي. متصفح المستخدم يجلب بلاطات الخرائط من `tile.openstreetmap.org`.

## 2. ملف `.env` غير الإنتاجي

```ini
APP_NAME="F2F"
APP_ENV=staging
APP_KEY=                    # php artisan key:generate
APP_DEBUG=false
APP_URL=https://f2f.hcsyria-apps.org
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3308                # على هذا المضيف: 3306 هو MySQL 5.7
DB_DATABASE=<اسم القاعدة>
DB_USERNAME=<المستخدم>
DB_PASSWORD=<خاص>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log

F2F_SEED_PASSWORD=<قوية، 10 محارف على الأقل>
```

- `chmod 600 .env`. لا يدخل git ولا النسخة الاحتياطية؛ احفظ نسخة منه في مدير كلمات المرور.
- متغيرات `F2F_SOURCE_*` لأداة النقل المحلية ولا توضع على المضيف.
- لا تغيّر `APP_NAME` بعد التشغيل: منه اسم كعكة الجلسة وبادئة الـ cache (وفيها مسودات الاستبيانات).
- لا توجد أعمدة مشفرة بـ `APP_KEY`؛ فقدانه يُخرج المستخدمين فقط.

## 3. التثبيت الأول

في اللوحة: PHP 8.3+ للنطاق الفرعي، قاعدتا MySQL 8 ومستخدم، النطاق الفرعي بجذر `www/f2f/public`، Force HTTPS، وقفل المعاينة. **لا تربط أي تطبيق WebApps بالنطاق** (يستولي على الطلبات ويعطي 503).

```bash
umask 022
cd ~/www && git clone https://github.com/HopeITs/hc_relief_website.git f2f
cd f2f && git checkout rebuild
composer install                      # مع حزم التطوير هذه المرة: بيانات التجربة تحتاج Faker
cp .env.example .env                  # ثم عدّله كما في القسم 2
chmod 600 .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force           # بيانات مصطنعة وحسابات admin/data/viewer/finance/monitoring
composer install --no-dev --optimize-autoloader
```

ملفات الواجهة (`public/build`) ليست في git. على هذا المضيف Node متاح داخل صدفة المشروع فقط:

```bash
sureapp project shell node
cd /home/<account>/www/f2f && npm ci && npm run build
exit
```

```bash
chmod -R u+rwX,go-rwx storage bootstrap/cache
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

- نفّذ `db:seed` **قبل** `config:cache`: بعده لا تُقرأ `F2F_SEED_PASSWORD` ولا تُنشأ الحسابات.
- لا تشغّل `db:seed` على قاعدة فيها بيانات حقيقية: لا يوجد في البذور حارس يمنع ذلك.
- لا يلزم `storage:link`: كل الملفات خاصة.
- لا تنفّذ `umask 077` في جلسة التحديث نفسها: يصير `public/.htaccess` غير مقروء ويجيب الموقع 403.

### التخزين الخاص

كل المرفقات والشعارات والتواقيع في `storage/app/private`، وتُسلَّم عبر مسارات تتحقق من الصلاحية. هذا المجلد خارج git و**هو بيانات**: يُنسخ احتياطياً مع القاعدة ولا يُحذف عند أي تحديث.

### فحص بعد النشر

- `/up` يجيب 200، و`/ar/login` يفتح عبر HTTPS، و`http://` يحوّل إليه.
- `/.env` و`/.git/config` وأي مسار تحت `/storage/` تجيب 403 أو 404.
- دخول بكل دور، فتح العائلات والتوزيعات والتقارير وسجل الأحداث، رفع مرفق وتنزيله، وتصدير جدول.
- `storage/logs/` بلا أخطاء جديدة.

## 4. التحديث

```bash
cd ~/www/f2f && git fetch origin
```

```bash
bash tools/ops/deploy.sh origin/rebuild ~/private/f2f-backups
```

السكربت: وضع الصيانة ← نسخة احتياطية ← `merge --ff-only` ← `composer install --no-dev` ← بناء الواجهة إن تغيرت ← `migrate --force` ← caches ← فتح الموقع. عند أي فشل **يبقى الموقع في الصيانة**.

على مضيف بلا `npm` يتوقف عند البناء برسالة واضحة: ابنِ داخل صدفة Node (القسم 3) ثم:

```bash
ASSETS_BUILT=1 bash tools/ops/deploy.sh origin/rebuild ~/private/f2f-backups
```

- إن توقف لسبب آخر، أصلحه وأعد التشغيل. نسخة التراجع هي **أول** نسخة أخذها التشغيل الأول، لا نسخ الإعادة.
- إن لم يكن `mysql`/`mysqldump` في `PATH` من إصدار 8: `MYSQL_BIN=/path/mysql DUMP_BIN=/path/mysqldump bash ...`
- لا تستعمل `optimize:clear` ولا `cache:clear`: تمحوان مسودات الاستبيانات غير المحفوظة (عمرها 7 أيام في الـ cache).

## 5. النسخ الاحتياطي

```bash
bash tools/ops/backup.sh ~/private/f2f-backups
```

ينشئ مجلداً بتاريخ ووقت فيه: `database.sql.gz`، `files.tar.gz` (كل `storage/app` عدا الرفع المؤقت)، `fingerprint.txt` (عدد وبصمة كل جدول وكل ملف، والمراجع التي بلا ملف)، `info.txt` (الـ commit)، `SHA256SUMS`. المجلد خارج الموقع وبصلاحيات المالك فقط.

للنسخة المتطابقة تماماً: `php artisan down` قبلها و`php artisan up` بعدها. نسخة ليلية أثناء العمل صالحة للاستعادة، لكن فحص المطابقة قد يظهر فرق ما كُتب أثناءها.

cron يومي مقترح من اللوحة (يحتاج تأكيد مسار `php` و`mysqldump`):

```cron
30 2 * * * bash $HOME/www/f2f/tools/ops/backup.sh $HOME/private/f2f-backups >> $HOME/private/f2f-backup.log 2>&1
```

الحذف الدوري ونقل نسخة خارج المضيف (مشفرة متى صارت البيانات حقيقية) غير مؤتمتين: ينتظران قرار البند 8.

## 6. الاستعادة

الاستعادة لا تكتب فوق شيء: قاعدة **فارغة** ومجلد **فارغ**.

```bash
bash tools/ops/restore.sh ~/private/f2f-backups/<التاريخ> <القاعدة الفارغة> ~/private/f2f-restore/app
```

يتحقق من `SHA256SUMS`، يحمّل القاعدة، يمسح الجلسات، يفك الملفات، ثم يقارن البصمة ويطبع `OK` أو الفروق. (البصمات تُقارن على إصدار الخادم نفسه فقط.)

لتحويل الموقع إلى النسخة المستعادة:

```bash
php artisan down
mv storage/app ~/private/f2f-app-replaced-$(date +%F) && mv ~/private/f2f-restore/app storage/app
nano .env                              # DB_DATABASE=<القاعدة المستعادة>
php artisan config:clear && php artisan config:cache
php artisan up
```

على المضيف تُفرَّغ قاعدة الاستعادة أو تُعاد من اللوحة قبل استعمالها ثانية.

## 7. التراجع

أولاً خذ نسخة من الحالة المعطوبة (`backup.sh`) كي لا يضيع ما أُدخل بعد النشر. الـ commit السابق مكتوب في `info.txt` لنسخة ما قبل النشر.

**أ. لم يطبّق النشر ترحيلات** — الكود فقط:

```bash
php artisan down
git checkout <commit السابق>
composer install --no-dev --optimize-autoloader
npm ci && npm run build                # أو داخل صدفة Node
php artisan config:clear && php artisan route:clear && php artisan view:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

**ب. طبّق ترحيلات** — استعد نسخة ما قبل النشر في قاعدة ومجلد جديدين (القسم 6)، ثم نفّذ خطوات (أ) مع تبديل `DB_DATABASE` و`storage/app` قبل `config:cache`. **كل ما أُدخل بعد النسخة يغيب عن الموقع** ويبقى في نسخة الحالة المعطوبة.

**ج. من الشكل الجديد إلى القديم** — على القاعدة نفسها وبلا أي تراجع عن الترحيلات. قبل نشر القديم: `php artisan accounts:scoped` يعرض الحسابات المحصورة بمحافظات أو ممولين، ثم `php artisan accounts:scoped --deactivate` يوقفها. بعد العودة إلى الجديد تُفعَّل من صفحة الحسابات؛ الأمر نفسه بلا خيارات يعرض الموقوف منها.

لا تعتمد على `migrate:rollback`: دوال التراجع ترفض العمل حين توجد بيانات لا يتسع لها المخطط القديم، وقد تفقد غيرها.

بعد التراجع يبقى git على commit منفصل؛ التحديث التالي بـ `deploy.sh origin/rebuild` يعيده للأمام (على الإصلاح، لا على الإصدار المعطوب نفسه).

## 8. مفتوح قبل الإنتاج (T34)

- **لم تُجرَّب السكربتات على MySQL 8.4 ولا على Linux**؛ أول نشر على المضيف هو تجربتها. نفّذ هناك دورة القسمين 5 و6 قبل الاعتماد عليها.
- أداة النقل ترفض العمل خارج `local/testing`، فالنقل النهائي يُنفَّذ محلياً ثم تُنقل القاعدة. نقل dump من MariaDB المحلية إلى MySQL 8.4 **غير مجرَّب** (عميل MySQL قد يرفض سطر `sandbox mode` في رأس ملف MariaDB)، وملفات `storage/app/private` تُنقل معه.
- حسابات الإنتاج: لا يوجد أمر لإنشاء أول مدير؛ يُحسم مع نقل الحسابات.
- `RoleAccountsSeeder` و`SyntheticDataSeeder` بلا حارس بيئة (حارس موقع Micro Projects غير موجود هنا).
- أداء التصدير والتقارير وحدود الذاكرة على البيانات الكاملة ضمن T31.

## بريد الدعم (T35)

أضف `F2F_SUPPORT_EMAIL=<العنوان>` إلى `.env` على الخادم ثم `php artisan config:cache`. اتركه غير موجود لإخفاء الرابط.
