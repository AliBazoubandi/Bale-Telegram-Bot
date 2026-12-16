<p align="center">
  <img src="assets/send-message-icon.jpg" alt="SendMessageBots Icon" width="110" style="border-radius: 22px; box-shadow: 0 8px 24px rgba(0,0,0,0.15);" />
</p>

# SendMessageBots - سامانه یکپارچه ارسال پیام و نوتیفیکیشن

سامانه بومی، سبک و امن برای ارسال خودکار پیام، عکس و فایل‌های ضمیمه (PDF، فاکتور و...) به کاربران از طریق پیام‌رسان‌های **تلگرام (Telegram)** و **بله (Bale)** همراه با پنل مدیریت تحت وب، سیستم تعاملی دریافت شماره تماس، ماشین وضعیت مکالمه و API اختصاصی برنامه‌های فرستنده.

توسعه‌یافته با **Plain PHP 8.x + MySQLi**، بدون وابستگی به Composer یا فریم‌ورک‌های سنگین.

---

## ✨ قابلیت‌های کلیدی

- **پشتیبانی همزمان از تلگرام و بله:** ارسال پیام از طریق ساختار ماژولار و رابط یکپارچه [`MessengerClientInterface`](src/Messenger/MessengerClientInterface.php).
- **سیستم مدیریت و ثبت خودکار مخاطبین:** ثبت خودکار مخاطبین از طریق دکمه «اشتراک‌گذاری شماره» در بات تلگرام و بله، به همراه امکان ثبت دستی، ویرایش، حذف، تنظیم پلتفرم ترجیحی و اتصال مستقیم شناسه‌های چت (Chat ID) و نام‌های کاربری در پنل مدیریت.
- **ارسال نوتیفیکیشن از طریق API و متد PHP:** امکان ارسال متن، لینک و فایل ضمیمه (عکس یا PDF) به شماره تلفن مخاطب از طریق [`api_send.php`](api_send.php) یا کلاس [`NotificationSender`](src/NotificationSender.php).
- **پاسخ‌گویی هوشمند در گروه‌ها (Group Q&A + AI Agent Harness):** با افزودن ربات به گروه‌های تلگرام یا بله، اعضا می‌توانند با تگ کردن ربات (`@bot_username`)، دستور `/ask` یا ریپلای روی پیام ربات سؤال بپرسند؛ سؤالات همراه با شناسه یکتای گروه (`group_uid`) در دیتابیس ذخیره شده، به اندپوینت ایجنت هوشمند (Hermes، Claude، OpenAI-compatible یا سرور اختصاصی) ارسال می‌شوند و پاسخ در همان گروه ارسال می‌گردد.
- **مدیریت و تقسیم هوشمند پیام‌های طولانی (Message Chunking):** متون طولانی بر اساس خطوط، خطوط جداکننده و شروع بخش‌ها (فروشگاه‌ها/آیتم‌ها) بدون ناقص شدن محتوا به چند پیام متوالی تقسیم می‌شوند؛ هر بخش با شماره‌گذاری `X/Y` در خط نخست و تکرار هدر اصلی ارسال می‌شود تا عرض پیام‌ها یکنواخت و خوانا باقی بماند. متون همراه با فایل بالای ۱۰۲۴ کاراکتر نیز به صورت تفکیک‌شده ارسال می‌گردند.
- **تلاش مجدد ارسال پیام:** ارسال ناموفق به‌طور خودکار پس از ۵، ۱۰ و ۱۵ دقیقه (سه تلاش) دوباره انجام می‌شود؛ مدیر می‌تواند از پنل نیز ارسال مجدد را آغاز کند و متن کامل پیام را باز یا کپی کند.
- **سیستم پیامک دعوت خودکار (SMS Fallback):** در صورت عدم اتصال شماره مخاطب به تلگرام یا بله، سیستم به صورت هوشمند از طریق پروکسی پیامک، پیامک دعوتی حاوی لینک راه‌اندازی ربات برای مخاطب ارسال می‌کند.
- **امنیت سطح بالا:**
  - فایروال دسترسی وب در [`.htaccess`](.htaccess) و [`router.php`](router.php) برای محافظت از دایرکتوری‌های `src/`، `bin/`، `database/`، `scripts/` و فایل‌های پیکربندی.
  - اعتبارسنجی توکن محرمانه وبهوک‌ها (`WEBHOOK_SECRET`) برای جلوگیری از حملات جعل درخواست.
  - جداسازی محل ذخیره‌سازی فایل‌های ضمیمه در خارج از مسیر وب (`storage/attachments`) و ارائه امن فقط به مدیران احرازشده.
  - سیستم ضدحمله Brute-Force مبتنی بر دیتابیس با جدول `login_throttles` برای مسدودسازی IP در صورت تلاش‌های ناموفق ورود به پنل.
  - حفاظت در برابر حملات CSRF در فرم‌های پنل مدیریت.
  - کوئری‌های کاملاً پارامتریزه (Prepared Statements) در تمام بخش‌ها.
- **پنل مدیریت مدرن:** طراحی واکنش‌گرا و راست‌چین با Tailwind CSS، تقویم شمسی (جلالی)، مدیریت مخاطبین، کانال‌های ارتباطی، برنامه‌های متصل و گزارش لاگ پیام‌ها.

---

## 📁 ساختار مخزن (Repository Structure)

```text
SendMessageBots/
├── admin/                 # پنل مدیریت تحت وب (داشبورد، لاگ‌ها، مخاطبین، برنامه‌ها)
├── assets/                # دارایی‌های عمومی (لوگوی ربات، آیکون سامانه، تصاویر پلتفرم‌ها)
│   └── send-message-icon.jpg   # آیکون و نشان اصلی سامانه ارسال پیام
├── bin/                   # ابزارهای خط فرمان (CLI)
│   ├── check_requirements.php  # بررسی سلامت و نیازمندی‌های سیستم
│   ├── create_admin.php        # ساخت حساب کاربری مدیر
│   ├── process_group_question.php # پردازشگر پس‌زمینه سؤالات گروهی با AI Agent
│   ├── retry_failed_messages.php  # پردازش تلاش‌های مجدد موعدرسیده
│   ├── register_app.php        # ثبت برنامه فرستنده جدید و دریافت app_key
│   ├── register_webhooks.php   # ثبت خودکار وبهوک‌های تلگرام و بله
│   └── setup_db.php            # راه‌اندازی دیتابیس و اجرای مایگریشن‌ها
├── database/              # اسکریپت‌های SQL
│   ├── schema.sql              # ساختار اولیه دیتابیس
│   ├── migrate_admin.sql       # جدول مدیران
│   ├── migrate_attachments.sql # تغییرات فیلد و جدول ضمیمه‌ها
│   ├── migrate_group_qa.sql    # جداول گروه‌ها و پرسش‌های گروهی (group_chats / group_questions)
│   └── migrate_message_retries.sql # تغییرات وضعیت و زمان‌بندی تلاش مجدد پیام‌ها
├── docs/                  # مستندات تکمیلی استقرار
│   └── WINDOWS_DEPLOYMENT_GUIDE.md  # راهنمای جامع استقرار سرور ویندوز
├── scripts/               # اسکریپت‌های اجرایی ویندوز (.bat)
│   ├── check_env.bat           # بررسی وضعیت محیط اجرا
│   ├── compile_tailwind.bat    # کامپایل استایل‌های Tailwind
│   ├── install_retry_worker.bat # زمان‌بندی کارگر تلاش مجدد پیام‌ها
│   ├── service_control.bat     # کنترل پنل سرویس ویندوز (شروع، توقف، لاگ‌ها)
│   ├── service_install.bat     # نصب سرویس پس‌زمینه در ویندوز (NSSM / Task Scheduler)
│   ├── service_uninstall.bat   # حذف سرویس ویندوز
│   ├── set_webhooks.bat        # اسکریپت ثبت وبهوک‌ها با دریافت آدرس دامنه
│   ├── setup_database.bat      # راه‌اندازی خودکار پایگاه داده
│   └── start_server.bat        # اجرای مستقیم وب‌سرور توسعه/تولید
├── src/                   # کدهای اصلی و کلاس‌های سیستم
│   ├── bootstrap.php           # فایل بارگذاری مرکزی (Single Require Hub)
│   ├── Db.php                  # درایور اتصال امن به پایگاه داده
│   ├── Env.php                 # پارسر فایل تنظیمات محیطی (.env)
│   ├── AttachmentValidator.php # اعتبارسنجی MIME و ذخیره امن فایل‌ها
│   ├── AgentClient.php         # کلاینت ارتباط با Agent API (Hermes / Claude / OpenAI / Custom)
│   ├── ConversationHandler.php # مدیریت تعاملی پیام‌ها و مکالمات بات
│   ├── GroupQuestionHandler.php # مدیریت سؤالات تگ‌شده در گروه‌ها و ارسال پاسخ به همان گروه
│   ├── NotificationSender.php  # موتور ارسال پیام به کاربران بر اساس شماره
│   ├── PhoneNormalizer.php     # استانداردسازی شماره‌های ایرانی
│   ├── WebhookGuard.php        # گارد امنیتی بررسی توکن محرمانه وبهوک‌ها
│   ├── Jalali.php              # تبدیل تاریخ میلادی به شمسی
│   └── Messenger/              # ماژول ارسال پیام تلگرام و بله
├── tools/                 # ابزارهای کمکی
│   ├── example_send.php        # نمونه کد ارسال نوتیفیکیشن با PHP
│   └── run_hidden.vbs          # اجرای بی‌صدا در پس‌زمینه ویندوز
├── .env.example           # قالب متغیرهای محیطی
├── .htaccess              # قواعد امنیتی وب‌سرور آپاچی
├── docker-compose.yml     # پیکربندی تونل ngrok و محیط Docker
├── Dockerfile             # تصویر رسمی کانتینر
├── index.php              # صفحه فرود و معرفی در ریشه دامنه
├── router.php             # روتر امنیتی وب‌سرور پیش‌فرض PHP
├── api_send.php           # اندپوینت API دریافت درخواست‌های ارسال پیام
├── bale_webhook.php       # اندپوینت دریافت وب‌هوک بله
└── telegram_webhook.php   # اندپوینت دریافت وب‌هوک تلگرام
```

---

## ⚡ راه‌اندازی و استقرار سریع (ویندوز / XAMPP)

### ۱. تنظیم فایل `.env`
فایل `.env.example` را کپی کرده و به `.env` تغییر نام دهید، سپس مقادیر توکن‌ها و دیتابیس را پر کنید:
```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=notifier
DB_USER=root
DB_PASS=

# توکن‌های ربات‌ها (از BotFather در تلگرام و بازوی بات‌ساز در بله)
TELEGRAM_BOT_TOKEN=your_telegram_bot_token
BALE_BOT_TOKEN=your_bale_bot_token

# کلید محرمانه امنیتی برای وبهوک‌ها
WEBHOOK_SECRET=your_strong_secret_token

# توکن ngrok (در صورت استفاده از تونل)
NGROK_AUTHTOKEN=your_ngrok_token
```

### ۲. بررسی سلامت سیستم و ایجاد دیتابیس
1. در پنل XAMPP سرویس **MySQL** را روشن کنید.
2. اسکریپت **`scripts/check_env.bat`** را اجرا کنید تا از فعال بودن اکستنشن‌های PHP اطمینان حاصل شود.
3. روی **`scripts/setup_database.bat`** دوبار کلیک کنید (یا دستور `php bin/setup_db.php` را در خط فرمان اجرا نمایید) تا دیتابیس و تمام جداول به صورت خودکار ایجاد شوند.
4. سپس یک حساب کاربری مدیر اصلی ایجاد کنید:
   ```bash
   php bin/create_admin.php admin your_password "مدیر سیستم"
   ```

### ۳. اجرای وب‌سرور
می‌توانید به یکی از دو روش زیر سرور را اجرا کنید:

#### روش الف) اجرای مستقیم با اسکریپت اختصاصی (بدون نیاز به تنظیم آپاچی):
روی **`scripts/start_server.bat`** دوبار کلیک کنید. سرور روی پورت `8080` (یا پورت تنظیم‌شده در `APP_PORT`) بالا می‌آید:
- پنل ادمین: `http://localhost:8080/admin/`

#### روش ب) میزبانی در Apache (XAMPP VirtualHost):
در فایل `C:\xampp\apache\conf\extra\httpd-vhosts.conf` تنظیم زیر را قرار دهید:
```apache
<VirtualHost *:80>
    DocumentRoot "E:/php projects/SendMessageBots"
    ServerName localhost
    <Directory "E:/php projects/SendMessageBots">
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

---

## 🐳 اجرا با Docker Compose (همراه با MySQL و ngrok)

برای اجرای یکپارچه برنامه، دیتابیس MySQL و تونل `ngrok` در کانتینرها:
1. در فایل `.env` مقادیر توکن ربات‌ها، `NGROK_AUTHTOKEN` و `AGENT_*` را تنظیم کنید (در صورت اشغال بودن پورت `8080` روی سیستم میزبان، `DOCKER_APP_PORT=8081` را تنظیم نمایید).
2. تمام سرویس‌ها را بسازید و اجرا کنید:
```bash
docker compose up -d --build
```
3. اگر دیتابیس از قبل وجود دارد، قبل از استفاده از نسخه جدید، مایگریشن‌ها را اجرا کنید. این فرمان ساختار دیتابیس را به‌روز می‌کند و اطلاعات موجود را حذف نمی‌کند:
```bash
docker compose exec app php bin/setup_db.php
```
در دیتابیس تازه، ساختار اولیه از `database/schema.sql` ساخته می‌شود؛ اجرای فرمان بالا برای اطمینان از اعمال همه مایگریشن‌ها نیز مناسب است.
4. در اولین اجرا، یک کاربر مدیر ایجاد کنید:
```bash
docker compose exec app php bin/create_admin.php admin your_password "مدیر سیستم"
```
5. سرویس `retry-worker` هر دقیقه پیام‌های موعدرسیده را بررسی می‌کند. سرویس `ngrok` در `docker-compose.yml` به صورت خودکار به `app:80` متصل می‌شود. آدرس عمومی HTTPS را از داشبورد `http://localhost:4040` برداشته و وب‌هوک‌ها را ثبت کنید:
```bash
docker compose exec app php bin/register_webhooks.php "https://your-subdomain.ngrok-free.dev"
```
6. پنل مدیریت روی `http://localhost:8080/admin/` (یا پورت تنظیم‌شده در `DOCKER_APP_PORT`) و دیتابیس MySQL روی پورت `3307` (`DOCKER_DB_PORT`) در دسترس است.

### اتصال Docker به Hermes API Gateway روی سیستم میزبان و ایمن‌سازی آن
اگر **Hermes** روی پورت پیش‌فرض `8642` روی سیستم میزبان اجرا می‌شود، در فایل `.env` تنظیمات زیر را قرار دهید تا کانتینر Docker مستقیماً به میزبان متصل شود:
```ini
AGENT_ENABLED=true
AGENT_API_URL=http://host.docker.internal:8642/v1/chat/completions
AGENT_API_FORMAT=hermes
AGENT_API_KEY=your_hermes_api_server_key
AGENT_MODEL=hermes-agent
AGENT_SAFE_MODE=true
AGENT_MAX_QUESTION_CHARS=2000
AGENT_RATE_LIMIT_PER_MIN=10
AGENT_REQUIRE_APPROVED_GROUP=false
```
**ایمن‌سازی بسیار مهم Hermes در برابر دستورات مخرب کاربران گروه:**
برای آنکه کاربران گروه نتوانند از طریق ربات دستورات سیستمی یا تغییر فایل روی سرور اجرا کنند، ابزارهای API Server هرمیس را در `config.yaml` غیرفعال کنید تا فقط پاسخ‌گویی متنی مجاز باشد (ابزارهای CLI شخصی شما دست‌نخورده باقی می‌مانند):
```bash
hermes config set platform_toolsets.api_server "[]"
```
پس از تغییر `.env`، سرویس `app` را بازآفرینی کنید:
```bash
docker compose up -d app
```

---

## 🔗 ثبت وبهوک‌ها (Webhooks)

پس از بالا آمدن سرور و دریافت دامنه اینترنتی یا آدرس HTTPS ngrok، اسکریپت ثبت وبهوک را اجرا کنید:
```bash
php bin/register_webhooks.php "https://your-subdomain.ngrok-free.dev"
```
یا فایل **`scripts/set_webhooks.bat`** را اجرا کرده و آدرس HTTPS را وارد نمایید. این ابزار به صورت خودکار:
1. وبهوک تلگرام را همراه با Secret Token تنظیم می‌کند.
2. وبهوک بله را ثبت و تنظیم می‌نماید.
3. منوی دستورات ربات را در هر دو پیام‌رسان بارگذاری می‌کند.

---

## 🚀 اجرای ۲۴/۷ به عنوان سرویس ویندوز (Windows Service)

جهت اجرای مداوم در سرور حتی پس از ری‌استارت و بدون نیاز به لاگین کاربر:
1. روی **`scripts/service_install.bat`** راست‌کلیک کرده و **Run as administrator** را بزنید.
2. گزینه **[2] (Windows Task Scheduler)** یا گزینه **[1] (NSSM)** را انتخاب کنید.
3. وضعیت سرویس و مشاهده خروجی لاگ‌ها از طریق **`scripts/service_control.bat`** مدیریت می‌شود.

این نصب‌کننده کارگر تلاش مجدد پیام‌ها را نیز زمان‌بندی می‌کند. در صورت میزبانی مستقیم با Apache/XAMPP، فایل **`scripts/install_retry_worker.bat`** را یک‌بار با دسترسی Administrator اجرا کنید تا تلاش‌های خودکار فعال شوند. پس از به‌روزرسانی نسخه، `php bin/setup_db.php` را برای اعمال مایگریشن‌ها اجرا کنید. در Docker، سرویس `retry-worker` این کار را انجام می‌دهد؛ برای دیتابیس موجود، پیش از اتکا به تلاش مجدد، مایگریشن‌ها را با `docker compose exec app php bin/setup_db.php` اعمال کنید. پیام ناموفق پس از ۵ دقیقه و در صورت شکست، ۱۰ و سپس ۱۵ دقیقه بعد دوباره امتحان می‌شود؛ مدیر نیز می‌تواند آن را از صفحه پیام‌ها دستی ارسال کند.

---

## 📡 راهنمای ارسال پیام از طریق API ([`api_send.php`](api_send.php))

### ۱. ثبت برنامه فرستنده
برای دریافت کلید دسترسی (`app_key`) برای سیستم یا نرم‌افزار حسابداری خود:
```bash
php bin/register_app.php "سیستم مالی"
```

### ۲. ارسال درخواست POST
```bash
curl -X POST "http://localhost:8080/api_send.php" \
  -H "X-API-Key: YOUR_APP_KEY" \
  -F "phone=09123456789" \
  -F "message=سلام! فاکتور شماره ۱۲۳۴ صادر گردید." \
  -F "link=https://example.com/invoice/1234" \
  -F "attachment=@/path/to/invoice.pdf" \
  -F "attachment_type=document"
```

---

## 🤖 اتصال ربات به Agent Harness در گروه‌ها (Group Q&A)

ربات‌ها علاوه بر ارسال اعلان، می‌توانند در گروه‌های تلگرام و بله به سؤالات کاربران پاسخ دهند:
1. کاربر در گروه ربات را تگ می‌کند (`@bot_username سؤال شما`)، از دستور `/ask سؤال شما` استفاده می‌کند یا روی پیام قبلی ربات ریپلای می‌زند.
2. پیام همراه با `group_uid` (شناسه گروه)، مشخصات فرستنده و نام گروه در جدول `group_questions` ذخیره می‌شود.
3. سیستم سؤال را به اندپوینت تعریف‌شده در متغیر `AGENT_API_URL` در فایل `.env` ارسال می‌کند و پاسخ دریافتی را به همان گروه (و با ریپلای به پیام کاربر) برمی‌گرداند.

### تنظیم متغیرهای `.env` برای Agent API
```ini
AGENT_ENABLED=true
AGENT_API_URL=http://127.0.0.1:8000/ask
# فرمت‌ها: auto | custom | openai | hermes | anthropic
AGENT_API_FORMAT=auto
AGENT_API_KEY=
AGENT_MODEL=
AGENT_TIMEOUT=120
AGENT_ASYNC_PROCESSING=true
```
- **حالت `custom` (پیش‌فرض برای اندپوینت‌های اختصاصی):** بدنه JSON شامل `question`، `message`، `group_uid`، `group_title`، `platform` و `sender` ارسال می‌شود و پاسخ از فیلدهایی مانند `answer`، `response`، `reply`، `text`، `output` یا متن ساده خوانده می‌شود.
- **حالت `hermes` / `openai`:** با سرورهای سازگار با OpenAI (`/v1/chat/completions` و Hermes) کار می‌کند.
- **حالت `anthropic`:** با API پیام‌های Claude (`/v1/messages`) کار می‌کند.
- **نکته تلگرام:** در تلگرام می‌توانید با `@bot_username` مستقیماً ربات را تگ کنید؛ در صورت نیاز می‌توانید در `@BotFather` گزینه `/setprivacy` را بررسی کنید تا ربات پیام‌های منشن‌شده یا کل پیام‌های گروه را دریافت کند.

---

## 📖 مستندات جامع
برای توضیحات تکمیلی مراحل استقرار، عیب‌یابی و نکات ویژه محیط سرور، فایل **[`docs/WINDOWS_DEPLOYMENT_GUIDE.md`](docs/WINDOWS_DEPLOYMENT_GUIDE.md)** را مطالعه نمایید.
