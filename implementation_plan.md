# طرح جامع مهندسی، رفع نواقص (Gap Analysis) و ادغام موتور سرعت WP Rocket PRO در GOD SEO v2.0.0

> [!IMPORTANT]
> افزونه **GOD SEO v2.0.0** اکنون دو ابرپکیج **Rank Math SEO PRO + AI** و **WP Rocket PRO** را در یک هسته واحد، متن‌باز (Open-Source GPLv3)، بدون وابستگی به سرورهای لایسنس خارجی و کاملاً بومی‌سازی شده برای ایران و **AvalAI (`avalai.ir`)** متحد کرده است.

---

## ۱. بررسی شکاف‌ها (Gap Analysis) و قابلیت‌های اضافه‌شده به بخش سئو (فراتر از Rank Math PRO)

علاوه بر تمام قابلیت‌های نسخه ۱.۰ (شامل ۵ تب کامل متاباکس محصول و نوشته، ۲۰ اسکیمای پیشرفته، دیده شدن در هوش مصنوعی، ۴۰ ابزار تولید محتوای AvalAI، فایل `/llms.txt` و فید ترب و ایمالز)، موارد زیر در [class-pro-extensions.php](file:///e:/project/GOD%20Seo/includes/modules/class-pro-extensions.php) و [class-frontend.php](file:///e:/project/GOD%20Seo/includes/class-frontend.php) تکمیل شدند:

1. **متاباکس کامل سئوی دسته‌بندی‌های ووکامرس (`product_cat`)، دسته‌بندی نوشته‌ها (`category`) و برچسب‌ها**:
   - امکان تنظیم عنوان سئو، توضیحات متا، کلمه کلیدی اصلی، آدرس کنونیکال و متای Robots (`NoIndex`) برای هر دسته‌بندی محصول و مقاله + رندر خودکار در `<head>` فرانت‌اند.
2. **ویرایش سریع (Quick Edit) و عملیات دسته‌ای (Bulk Actions) در لیست نوشته‌ها و محصولات**:
   - ویرایش مستقیم کلمه کلیدی، عنوان سئو و وضعیت `NoIndex` از داخل جدول «همه محصولات / همه نوشته‌ها» بدون باز کردن ویرایشگر.
   - اکشن‌های دسته‌ای ۱ کلیکی: **تولید دسته‌ای عنوان و متای سئو با AvalAI**، **تبدیل دسته‌ای به Index** و **تبدیل دسته‌ای به NoIndex**.
3. **تولید دسته‌ای متا و متن جایگزین تصاویر با هوش مصنوعی (Bulk AI Meta & Bulk AI Alt Generator)**:
   - اسکن خودکار محصولات و مقالات فاقد متای سئو و تصاویر کتابخانه رسانه فاقد `alt` و تکمیل دسته‌ای آن‌ها با **AvalAI**.
4. **ویرایشگر زنده فایل `robots.txt` + خروجی CSV ریدایرکت‌ها + جدول وضعیت سیستم (System Status)**:
   - مدیریت مستقیم دستورات سفارشی `robots.txt`، دانلود بکاپ CSV از کل ریدایرکت‌ها و مشاهده وضعیت فنی سرور، PHP، حافظه و جداول دیتابیس.

---

## ۲. معماری موتور بومی سرعت و کش **WP Rocket PRO** ([class-speed-engine.php](file:///e:/project/GOD%20Seo/includes/modules/class-speed-engine.php))

```mermaid
flowchart LR
    Req["درخواست بازدیدکننده"] --> CacheCheck{"کش دیسک موجود است؟"}
    CacheCheck -- "بله (کمتر از ۱ میلی‌ثانیه)" --> ServeCache["ارسال آنی فایل HTML از wp-content/cache/god-seo-rocket/"]
    CacheCheck -- "خیر" --> Buffer["پردازش وردپرس + بافر خروجی GOD Speed Engine"]
    Buffer --> Opt1["۱. تزریق Critical CSS + Preconnect + Speculation Rules API"]
    Opt1 --> Opt2["۲. بهینه‌سازی تصویر اول LCP (fetchpriority=high) + حذف loading=lazy"]
    Opt2 --> Opt3["۳. تزریق خودکار ابعاد width/height تصاویر (رفع CLS) + جایگزینی WebP"]
    Opt3 --> Opt4["۴. تعویق JS (Defer) + تأخیر اجرای اسکریپت‌ها تا تعامل کاربر (god-rocket/lazyload)"]
    Opt4 --> Opt5["۵. فشرده‌سازی HTML/CSS/JS + ذخیره در کش دیسک"]
    Opt5 --> ServeCache
```

### قابلیت‌های کلیدی پکیج سرعت (هم‌تراز و فراتر از WP Rocket PRO):
- **کش تمام‌صفحه روی دیسک (Full-Page HTML Disk Cache + Mobile Cache)**: ذخیره خروجی نهایی صفحات در `wp-content/cache/god-seo-rocket/` با تفکیک دسکتاپ/موبایل و استثنای خودکار صفحات سبد خرید (`/cart/`)، تسویه‌حساب (`/checkout/`) و کوکی‌های فعال ووکامرس.
- **پیش‌بارگذاری خودکار کش از روی نقشه سایت (Sitemap Cache Preloader)**: کرال خودکار صفحات اصلی و محصولات برای گرم نگه‌داشتن کش پس از هر بار پاکسازی.
- **تأخیر اجرای جاوااسکریپت تا تعامل کاربر (Delay JS Execution — `god-rocket/lazyload`)**: تبدیل اسکریپت‌های سنگین (مانند Google Tag Manager، Analytics، چت آنلاین رایچت/گفتینو/کریسپ و یکتانت) به `type="god-rocket/lazyload"` و اجرای آن‌ها به محض اولین حرکت موس، لمس صفحه یا اسکرول (بهبود چشمگیر **INP** و **TBT**).
- **بهینه‌سازی هوشمند Core Web Vitals (LCP, CLS, INP)**:
  - افزودن خودکار `fetchpriority="high"` به اولین تصویر بالای صفحه (LCP) و حذف اجباری `loading="lazy"` از آن.
  - افزودن `loading="lazy" decoding="async"` به سایر تصاویر و `<iframe>`ها (آپارات، یوتیوب، نقشه).
  - استخراج و تزریق خودکار ابعاد `width` و `height` تصاویر فاقد ابعاد از فایل فیزیکی برای صفر کردن **CLS**.
  - جایگزینی خودکار تصاویر `.jpg`/`.png` با نسخه `.webp` در صورت وجود در پوشه آپلود.
  - اعمال خودکار `content-visibility: auto; contain-intrinsic-size: auto 500px;` برای بخش‌های پایین صفحه (فوتر، نظرات، محصولات مرتبط).
- **فناوری مدرن Speculation Rules API مرورگر (`<script type="speculationrules">`)**: پیش‌بارگذاری هوشمند صفحات بعدی با حساسیت `moderate` و استثنای خودکار لینک‌های `/wp-admin/`، `add-to-cart`، `/cart/` و `/checkout/`.
- **حذف بار اضافی وردپرس و ووکامرس (Bloat Remover) + بهینه‌ساز ۱ کلیکی دیتابیس MySQL**:
  - غیرفعال‌سازی هوشمند ایجکس سنگین `wc-cart-fragments` ووکامرس زمانی که سبد خرید خالی است، حذف ایموجی‌ها، Embedها، Dashicons مهمان، Query Strings و محدودسازی Heartbeat API.
  - پاکسازی ۱ کلیکی رونوشت‌های قدیمی، پیش‌نویس‌های خودکار، اسپم‌ها، Transientهای منقضی و اجرای دستور `OPTIMIZE TABLE` روی جداول دیتابیس.
