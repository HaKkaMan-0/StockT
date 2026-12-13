# StockT 安裝手冊（Windows + XAMPP）

有兩種裝法：

| | 免安裝版（交作業、給老師） | 完整安裝（自己長期用） |
|---|---|---|
| 檔案 | `stockt.zip`（一個資料夾） | `StockT-日期.zip`（兩個資料夾） |
| 要做的事 | 資料夾放進 `htdocs`、開 Apache 和 MySQL、phpMyAdmin 匯入 `stockt.sql` | 確認 `php.ini`、跑安裝指令、一直開著 worker |
| 帳號 | 已經建好管理員和 10 組邀請碼（帳號密碼另外給） | 安裝時自己設定 |
| 行情更新 | 有人開著網頁時才更新 | worker 一直更新，富果有即時推送 |

資料庫用 XAMPP 附的 MySQL（MariaDB）。每台電腦有自己的資料庫，帳號、邀請碼、模擬交易紀錄都只存在那台電腦。

---

## 0. 免安裝版（老師只要做這一節）

zip 最上層的「給老師的說明.txt」是同一套步驟（以 Apache 用 8080 埠為例；用 80 埠的話，網址拿掉「:8080」）。

1. 解壓縮 `stockt.zip`，把 `stockt` 資料夾整個放進 XAMPP 的 `htdocs`（例如 `C:\xampp\htdocs\stockt`）。資料夾可以改名，網址跟著改就好（資料庫名稱寫在 `data\config.php`，不會跟著變）。
2. XAMPP Control Panel 按 Apache 和 MySQL 的 **Start**。
3. 匯入資料庫（只要做一次）：
   1. 瀏覽器開 `http://localhost:8080/phpmyadmin/`
   2. 點上方的「匯入」
   3. 按「選擇檔案」（有的瀏覽器顯示「瀏覽…」），選 `C:\xampp\htdocs\stockt\data\stockt.sql`
   4. 捲到最下面按「匯入」，出現綠色的成功訊息即可。會建立一個資料庫（名稱寫在帳號檔和 `data\config.php` 的 `db_name`，預設 `stockt`），帳號和資料都已經在裡面。
4. 瀏覽器開 `http://localhost:8080/stockt/`，用另外提供的管理員帳號密碼登入。右上角「管理」可以產生、停用邀請碼，看使用者。

說明：

- 沒有先匯入的話，網頁會顯示「還沒匯入資料庫」，上面有「建立資料庫」按鈕，按一下也能建好（只能從本機開的網頁按）。
- MySQL 有設密碼、或帳號不是 root：用記事本打開 `stockt\data\config.php`，改 `db_pass`、`db_user`，存檔後重新整理。
- 匯入時出現 `#1050` 或「already exists」：之前匯入過，直接開網址。網頁如果顯示「資料庫和這份網站對不上」，照網頁上的步驟做。
- 不用執行任何指令，也不用開 worker。有人開著看盤頁時，網站會順便更新行情、撮合委託。
- 用模擬行情（價格是程式產生的，不是真實報價）；任何時間都能模擬下單。
- 設定檔和 `stockt.sql` 在 `stockt\data\`，`.htaccess` 已經擋掉瀏覽器讀取。這個資料夾要一起放著，不要刪。
- 網頁顯示「連不到 MySQL」「PHP 沒有開啟 MySQL 功能」「MySQL 帳號或密碼不對」等訊息時，照畫面上的步驟做。

下面第 1–13 節是**完整安裝**的步驟。

---

## 1. 需要的軟體

| 項目 | 版本 | 說明 |
|---|---|---|
| Windows | 10 或 11 | macOS、Linux 也可以，路徑自己對應 |
| [XAMPP](https://www.apachefriends.org/) | **8.2 以上**（內含 PHP 8.2+、MariaDB 10.4+） | 用到 Apache、PHP、MySQL（MariaDB）。開發時用 PHP 8.3、MariaDB 10.11 測試 |
| 瀏覽器 | Chrome、Edge、Firefox、Safari 新版 | 手機也可以看 |
| 富果帳號（選用） | — | 要看真實行情才需要，每個人用自己的金鑰；沒有就用模擬行情 |

PHP 擴充（下一步會確認）：`pdo_mysql`、`curl`、`openssl`。

---

## 2. 放檔案

1. 解壓縮 `StockT-日期.zip`，會得到一個 `StockT-日期` 資料夾，裡面有 `htdocs\stock`、`stock_data` 兩個資料夾和這份手冊。
2. 依下表把兩個資料夾**複製**進 XAMPP（XAMPP 預設裝在 `C:\xampp`）：

   | `StockT-日期` 裡的 | 放到 |
   |---|---|
   | `htdocs\stock\` | `C:\xampp\htdocs\stock\` |
   | `stock_data\` | `C:\xampp\stock_data\` |

   `stock_data` 一定要放在 `htdocs` **外面**（和 `htdocs` 同一層）。設定檔（資料庫帳密、加密金鑰）放在這裡，瀏覽器拿不到。

放好後應該長這樣：

```
C:\xampp\
├─ htdocs\
│  └─ stock\        index.php、home.php、login.php…
├─ stock_data\      seed.php、worker.php、schema.sql、config.example.php
└─ php\php.exe
```

---

## 3. 確認 PHP 擴充、啟動 MySQL

1. 用記事本打開 `C:\xampp\php\php.ini`。
2. 搜尋下面三行，確認行首沒有分號 `;`（XAMPP 預設已經打開；有分號就刪掉）：
   ```
   extension=pdo_mysql
   extension=curl
   extension=openssl
   ```
3. 存檔。Apache 如果已經開著，到 XAMPP Control Panel 按 Apache 的 **Stop** 再 **Start**。
4. XAMPP Control Panel 按 MySQL 的 **Start**（下一步的安裝指令要連 MySQL）。

---

## 4. 執行安裝（建資料庫、管理員帳號、邀請碼）

跑 `seed.php` 會**自動建立 MySQL 資料庫**（預設名稱 `stockt`，用 XAMPP 預設的 root、沒有密碼連線）和所有資料表，不用自己開 phpMyAdmin。MySQL 有設密碼的話，先跑一次（會建立 `config.php` 後顯示「MySQL 帳號或密碼不對」），改好 `config.php` 的 `db_user`、`db_pass` 再跑一次。

打開「命令提示字元」（開始 → 輸入 `cmd`），執行：

```
C:\xampp\php\php.exe C:\xampp\stock_data\seed.php
```

畫面會問兩個問題：

1. **管理員帳號**：老師用的帳號。英文、數字、底線 3–20 字；直接按 Enter 用 `admin`。
2. **管理員密碼**：至少 8 個字元。直接按 Enter 會**自動產生隨機密碼**。

   輸入的密碼會顯示在畫面上，旁邊沒人時再輸入。

接著會印出：

- 管理員帳號和密碼（自動產生的密碼**只顯示這一次**，請抄下來）。
- **10 組邀請碼**，有效到 30 天後那一天（整天都能用），每組只能註冊一個帳號。

```
已建立管理員 teacher（密碼是你剛才輸入的）。
邀請碼（每組只能用一次，有效到 2027-01-11）：
  F864811170
  B7ECA2B6F3
  …
註冊網址：http://localhost/stock/register.php?code=邀請碼
```

第一次執行還會自動建立 `C:\xampp\stock_data\config.php`（設定檔，內含 MySQL 連線設定和隨機加密金鑰）。這個檔案**不要傳給別人、不要上傳到 Git**。

> 程式裡沒有寫死任何帳號或密碼：每台電腦安裝時各自產生。

---

## 5. 啟動

1. **Apache**：XAMPP Control Panel → Apache 按 **Start**。
2. **worker（行情程式）**：另開一個命令提示字元，執行下面這行，**視窗一直開著不要關**：
   ```
   C:\xampp\php\php.exe C:\xampp\stock_data\worker.php
   ```
   worker 負責抓行情、撮合模擬委託。沒跑 worker，看盤頁上方會出現「worker 沒在跑」的橫幅。
3. 瀏覽器打開 <http://localhost/stock/>，會看到 StockT 首頁。

---

## 6. 管理員（老師）

1. 按右上角「登入」，用第 4 步的管理員帳號登入（帳號不分大小寫）。
2. 看盤頁右上角有「**管理**」按鈕：
   - **產生邀請碼**：一次 1–50 組，有效 1–365 天。新產生的碼會列在一個方框裡，可以整批複製。
   - **停用邀請碼**：還沒用掉的碼可以停用，停用後不能拿來註冊。
   - **使用者**：誰註冊了、誰邀請的、有沒有填富果金鑰、現金與委託數。不會顯示任何人的密碼或金鑰。
3. 想改密碼：「設定」→「變更密碼」。

用命令列也可以做（在命令提示字元執行）：

| 要做的事 | 指令 |
|---|---|
| 再產生 10 組邀請碼（60 天有效） | `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php invite 10 --days=60` |
| 把某個帳號設成管理員（帳號不存在就建立，給隨機密碼） | `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php admin 帳號` |
| 忘記密碼：產生新的隨機密碼 | `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php passwd 帳號` |

---

## 7. 組員註冊

1. 管理員把一組邀請碼給組員。直接給連結最方便：`http://localhost/stock/register.php?code=邀請碼`，邀請碼會自動帶入。
2. 組員填帳號、密碼，按「註冊並登入」，會直接進到設定頁。
3. 組員登入後，也可以在「設定」→「邀請朋友」自己產生邀請碼（每人最多同時 5 組）。

> `localhost` 只代表「這台電腦」。組員要從**自己的電腦**連到你的電腦，請看第 10 節。
> 每個組員也可以各自在自己的電腦安裝一份，各自當管理員。

---

## 8. 富果行情金鑰（選用）

- 每個人登入後到「**設定**」→「**富果行情金鑰**」，貼上**自己的**富果 API 金鑰，按儲存。
  - 金鑰申請：富果開發者平台 <https://developer.fugle.tw/>（要有富果帳號）。
- 金鑰會用 `config.php` 裡的 `app_key` 加密後存進資料庫，網頁上只顯示最後 4 碼。
- 依富果規範，每個人要用自己的金鑰，不能共用、不能把行情轉給別人。
- **沒填金鑰也能用**：會自動改用模擬行情，代號旁標「模擬行情」。期末展示用模擬行情就可以。

---

## 9. 設定檔 `C:\xampp\stock_data\config.php`

安裝時自動建立，通常不用改。用記事本打開，常用的項目：

| 設定 | 預設 | 說明 |
|---|---|---|
| `db_host`、`db_port` | `127.0.0.1`、`3306` | MySQL 位置。XAMPP 的 MySQL 改過埠號才要改 |
| `db_name` | `stockt` | 資料庫名稱（`seed.php` 會自動建立） |
| `db_user`、`db_pass` | `root`、空 | MySQL 帳號密碼。XAMPP 預設 root 沒有密碼；有設密碼就填 |
| `app_key` | 安裝時隨機產生 | 加密富果金鑰用。**不要改、不要外流**；弄丟了大家要重新輸入富果金鑰 |
| `allow_mock` | `true` | 沒填富果金鑰的人用模擬行情 |
| `ca_file` | 空 | 富果連線出現憑證錯誤時填 `'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'`（見第 11 節） |
| `holidays` | 空 | 國定休市日，例如 `'2027-01-01'`，這些天不收單、不撮合 |
| `force_market_open` | `false`（免安裝版 `true`） | `true` = 任何時間都當作交易時段，隨時能模擬下單；`false` = 只有台股交易時間能下單 |
| `invite_days` | `7` | 一般使用者在設定頁產生的邀請碼幾天有效 |
| `initial_cash` | `1000000` | 新帳號的模擬資金 |

改完存檔即可；worker 要關掉再開一次才會讀到新設定。

---

## 10. 讓其他電腦連進來（選用）

1. 查這台電腦的 IP：命令提示字元執行 `ipconfig`，看「IPv4 位址」，例如 `192.168.1.23`。
2. 其他電腦（要在同一個網路）用瀏覽器開 `http://192.168.1.23/stock/`。
3. 連不到：Windows 防火牆要允許 Apache（`httpd.exe`）的私人網路連線。第一次開 Apache 時跳出的視窗要按「允許」。

只在學校或家裡的區域網路使用。這個網站沒有做成可以直接放上網際網路的設定。

---

## 11. 常見錯誤

| 看到的訊息／狀況 | 原因與解法 |
|---|---|
| `'php' 不是內部或外部命令` | 用完整路徑：`C:\xampp\php\php.exe …` |
| 網頁顯示「PHP 沒有開啟 MySQL 功能」或 `could not find driver` | 第 3 步的 `pdo_mysql` 沒打開，改完要重啟 Apache |
| 網頁或 `seed.php` 顯示「連不到 MySQL」 | XAMPP Control Panel 按 MySQL 的 Start；改過埠號的話改 `config.php` 的 `db_port` |
| 「MySQL 帳號或密碼不對」 | 改 `config.php` 的 `db_user`、`db_pass` |
| 網頁顯示「還沒建立資料庫」／「還沒匯入資料庫」 | 第 4 步還沒執行（完整安裝），或還沒在 phpMyAdmin 匯入 `stockt.sql`（免安裝版） |
| 網頁顯示「資料庫和這份網站對不上」 | 免安裝版：匯入沒有完成，或同名資料庫是別的版本。照網頁上的步驟做 |
| 網頁顯示「資料庫發生錯誤」和錯誤代碼 | 把畫面截圖、記下代碼，回報給維護的人 |
| `Call to undefined function curl_init()` | 第 3 步的 `curl` 沒打開 |
| 網頁顯示「找不到 stock_data/config.php」 | 第 4 步還沒執行，或 `stock_data` 放錯位置（要在 `C:\xampp\stock_data`，不是 `htdocs` 裡面） |
| 網頁顯示 404 Not Found | 網址要是 `http://localhost/stock/`；確認 `C:\xampp\htdocs\stock\index.php` 存在 |
| XAMPP 的 Apache 按 Start 後馬上停 | 80 埠被其他程式（IIS、Skype）佔用。XAMPP → Apache → Config → `httpd.conf`，把 `Listen 80` 改成 `Listen 8080`，網址改成 `http://localhost:8080/stock/` |
| 看盤頁上方「worker 沒在跑」 | 第 5 步的 worker 視窗被關掉了，再執行一次 |
| `SSL certificate problem`、富果一直連不上 | 在 `config.php` 設 `'ca_file' => 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'`，關掉 worker 再開 |
| 設定頁顯示「富果金鑰錯誤」 | 金鑰貼錯或過期，重新貼；10 分鐘後 worker 會再試 |
| 註冊時「邀請碼無效、已使用、已過期或已停用」 | 跟管理員要一組新的（管理頁或 `seed.php invite`） |
| 忘記密碼 | `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php passwd 帳號` |
| 「系統忙碌中，請再試一次」 | 別的請求正在寫資料庫，幾秒後重新整理即可；常出現就把 worker 關掉重開 |
| 晚上下單一直「未成交」或不能下市價單 | 台股交易時間是平日 9:00–13:30；展示時可暫時把 `force_market_open` 改成 `true` |
| 想清掉所有資料重來 | `seed.php --reset`：刪掉資料庫裡所有資料表重建，要輸入 yes 確認（會清掉所有帳號和交易紀錄） |

---

## 12. 更新到新版本

1. 關掉 worker 視窗。
2. 用新的 zip 覆蓋 `C:\xampp\htdocs\stock\` 和 `C:\xampp\stock_data\`。**`config.php` 不在 zip 裡，會保留**；資料在 MySQL 裡，也不受影響。
3. 再執行一次 `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php`：會補建新的資料表，不會刪資料，也不會重建管理員。（舊欄位不會自動修改；版本說明寫「要重建」時才用 `seed.php --reset`。）
4. 重新開 worker。瀏覽器按 Ctrl+F5 重新整理。

## 13. 備份

關掉 worker 後：

1. phpMyAdmin（`http://localhost/phpmyadmin/`）左邊點 `stockt` 資料庫 → 上方「匯出」→ 按「匯出」，存下 `.sql` 檔。
2. 複製 `C:\xampp\stock_data\config.php`。

兩個要一起備份：沒有 `config.php` 裡的 `app_key`，資料庫裡的富果金鑰解不開。

還原（phpMyAdmin 匯出的檔案沒有建立資料庫的指令，要先選好資料庫）：

1. phpMyAdmin 左邊點 `stockt`。沒有這個資料庫就按「新增」，名稱 `stockt`、排序規則選 `utf8mb4_unicode_ci`，按「建立」。
2. 資料庫裡要沒有資料表：有的話先在「操作」→「刪除資料庫 (DROP)」刪掉，再照第 1 步新增一個空的。
3. 選著 `stockt` 時按上方「匯入」，選備份的 `.sql` 檔，按「匯入」。
4. 把 `config.php` 放回 `C:\xampp\stock_data\`。

---

## 給維護的人：產生 PDF 與打包 zip

這一段只在 Git 裡，PDF 不會放。在專案根目錄（需要 Git、Node.js、Python 3、Playwright 的 Chromium；打包免安裝版還要一個可以連線的 MySQL／MariaDB）：

```
cd tools && npm install && node make-pdf.js && cd ..
tools/make-zip.sh
tools/make-portable-zip.sh stockt teacher
```

`make-portable-zip.sh` 產生免安裝版 `dist/stockt.zip`：網站資料夾加上 `data/`（`config.php`：隨機 `app_key`、資料庫名稱、打包標記 `build_id`，`force_market_open` 開啟；`stockt.sql`：建資料庫、資料表、管理員、10 組邀請碼（`--invite-days`，預設 90 天））。打包時在 MySQL 建一個暫存資料庫（`STOCKT_BUILD_HOST`／`_PORT`／`_USER`／`_PASS`，預設 127.0.0.1:3306 root 空密碼），用 `tools/export-sql.php` 先驗證（匯出→匯入→逐列比對→登入）再匯出，結束時暫存資料庫一定刪掉。資料庫名稱由資料夾名產生（`stockt` → `stockt`，`group3` → `stockt_group3`），可用 `--db=名稱` 指定。`stockt.sql` 最後一句是打包標記：匯入中斷或匯入到別組同名的資料庫，網站會顯示「資料庫和這份網站對不上」和處理步驟。管理員密碼和邀請碼寫在 `dist/stockt-帳號.txt`，不放進 zip，另外交給老師。打包時會抓一次證交所 STOCK_DAY_ALL 放進資料庫（首頁跑馬燈，老師電腦不用網路），收盤日期寫在帳號檔；連不到證交所時用瀏覽器另存 `https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL` 的 JSON，加 `--twse-json=檔案`。抓不到又沒檔案會停下來，加 `--allow-mock-ticker` 才會用模擬資料打包。`--market-hours` 會改成只在交易時間能下單。zip 最上層有「給老師的說明.txt」。

`make-pdf.js` 把這份 `INSTALL.md` 轉成 `dist/安裝手冊.pdf`（內嵌 Noto Sans TC 字型）。`make-zip.sh` 產生 `dist/StockT-日期.zip`：Git 追蹤的 `htdocs/`、`stock_data/`（程式、`schema.sql`、`config.example.php`）、`README.md` 加上 `安裝手冊.pdf`；不含 `.git`、`tests/`、`config.php`、資料庫或任何金鑰。改了 `INSTALL.md` 要先重產 PDF，否則 `make-zip.sh` 會停下來提醒。
