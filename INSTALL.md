# StockT 安裝手冊（Windows + XAMPP）

有兩種裝法：

| | 免安裝版（交作業、給老師） | 完整安裝（自己長期用） |
|---|---|---|
| 檔案 | `stockt.zip`（一個資料夾） | `StockT-日期.zip`（兩個資料夾） |
| 要做的事 | 資料夾放進 `htdocs`、開 Apache | 改 `php.ini`、跑安裝指令、一直開著 worker |
| 帳號 | 已經建好管理員和 10 組邀請碼（帳號密碼另外給） | 安裝時自己設定 |
| 行情更新 | 有人開著網頁時才更新 | worker 一直更新，富果有即時推送 |

每台電腦有自己的資料庫，帳號、邀請碼、模擬交易紀錄都只存在那台電腦。

---

## 0. 免安裝版（老師只要做這一節）

1. 解壓縮 `stockt.zip`，得到一個 `stockt` 資料夾。
2. 把 `stockt` 資料夾整個放進 XAMPP 的 `htdocs`（例如 `C:\xampp\htdocs\stockt`）。資料夾可以改名，網址跟著改就好。
3. XAMPP Control Panel 按 Apache 的 **Start**（MySQL 開不開都可以，這個網站不用 MySQL）。
4. 瀏覽器開 `http://localhost/stockt/`（Apache 用 8080 埠就是 `http://localhost:8080/stockt/`）。
5. 用另外提供的管理員帳號密碼登入。右上角「管理」可以產生、停用邀請碼，看使用者。

說明：

- 不用執行任何指令，也不用開 worker。有人開著看盤頁時，網站會順便更新行情、撮合委託。
- 用模擬行情（價格是程式產生的，不是真實報價）；任何時間都能模擬下單。
- 設定和資料庫在 `stockt\data\`，`.htaccess` 已經擋掉瀏覽器讀取。這個資料夾要一起放著，不要刪。
- 如果出現「PHP 沒有開啟 SQLite」：照畫面說明改 `php.ini`（見第 3 節），重開 Apache。

下面第 1–13 節是**完整安裝**的步驟。

---

## 1. 需要的軟體

| 項目 | 版本 | 說明 |
|---|---|---|
| Windows | 10 或 11 | macOS、Linux 也可以，路徑自己對應 |
| [XAMPP](https://www.apachefriends.org/) | **8.2 以上**（內含 PHP 8.2+） | 只需要 Apache 和 PHP，不用 MySQL。開發時用 PHP 8.3 測試 |
| 瀏覽器 | Chrome、Edge、Firefox、Safari 新版 | 手機也可以看 |
| 富果帳號（選用） | — | 要看真實行情才需要，每個人用自己的金鑰；沒有就用模擬行情 |

PHP 擴充（下一步會設定）：`pdo_sqlite`、`sqlite3`、`curl`、`openssl`。

---

## 2. 放檔案

1. 解壓縮 `StockT-日期.zip`，會得到一個 `StockT-日期` 資料夾，裡面有 `htdocs\stock`、`stock_data` 兩個資料夾和這份手冊。
2. 依下表把兩個資料夾**複製**進 XAMPP（XAMPP 預設裝在 `C:\xampp`）：

   | `StockT-日期` 裡的 | 放到 |
   |---|---|
   | `htdocs\stock\` | `C:\xampp\htdocs\stock\` |
   | `stock_data\` | `C:\xampp\stock_data\` |

   `stock_data` 一定要放在 `htdocs` **外面**（和 `htdocs` 同一層）。資料庫和加密金鑰放在這裡，瀏覽器拿不到。

放好後應該長這樣：

```
C:\xampp\
├─ htdocs\
│  └─ stock\        index.php、home.php、login.php…
├─ stock_data\      seed.php、worker.php、schema.sql、config.example.php
└─ php\php.exe
```

---

## 3. 打開 PHP 擴充

1. 用記事本打開 `C:\xampp\php\php.ini`。
2. 搜尋下面四行，把行首的分號 `;` 刪掉（已經沒有分號就不用改）：
   ```
   extension=pdo_sqlite
   extension=sqlite3
   extension=curl
   extension=openssl
   ```
3. 存檔。Apache 如果已經開著，到 XAMPP Control Panel 按 Apache 的 **Stop** 再 **Start**。

---

## 4. 執行安裝（建資料庫、管理員帳號、邀請碼）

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
- **10 組邀請碼**，30 天內有效，每組只能註冊一個帳號。

```
已建立管理員 teacher（密碼是你剛才輸入的）。
邀請碼（每組只能用一次，到 2027-01-11 23:04:59 前有效）：
  F864811170
  B7ECA2B6F3
  …
註冊網址：http://localhost/stock/register.php?code=邀請碼
```

第一次執行還會自動建立 `C:\xampp\stock_data\config.php`（設定檔，內含隨機加密金鑰）和 `app.sqlite`（資料庫）。這兩個檔案**不要傳給別人、不要上傳到 Git**。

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
| `could not find driver` 或 `Class "PDO" not found` | 第 3 步的 `pdo_sqlite` 沒打開，改完要重啟 Apache |
| `Call to undefined function curl_init()` | 第 3 步的 `curl` 沒打開 |
| 網頁顯示「找不到 stock_data/config.php」 | 第 4 步還沒執行，或 `stock_data` 放錯位置（要在 `C:\xampp\stock_data`，不是 `htdocs` 裡面） |
| 網頁顯示 404 Not Found | 網址要是 `http://localhost/stock/`；確認 `C:\xampp\htdocs\stock\index.php` 存在 |
| XAMPP 的 Apache 按 Start 後馬上停 | 80 埠被其他程式（IIS、Skype）佔用。XAMPP → Apache → Config → `httpd.conf`，把 `Listen 80` 改成 `Listen 8080`，網址改成 `http://localhost:8080/stock/` |
| 看盤頁上方「worker 沒在跑」 | 第 5 步的 worker 視窗被關掉了，再執行一次 |
| `SSL certificate problem`、富果一直連不上 | 在 `config.php` 設 `'ca_file' => 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'`，關掉 worker 再開 |
| 設定頁顯示「富果金鑰錯誤」 | 金鑰貼錯或過期，重新貼；10 分鐘後 worker 會再試 |
| 註冊時「邀請碼無效、已使用、已過期或已停用」 | 跟管理員要一組新的（管理頁或 `seed.php invite`） |
| 忘記密碼 | `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php passwd 帳號` |
| `database is locked` | 偶爾出現沒關係；常出現就把 worker 關掉重開 |
| 晚上下單一直「未成交」或不能下市價單 | 台股交易時間是平日 9:00–13:30；展示時可暫時把 `force_market_open` 改成 `true` |
| `seed.php` 說「這是改版前的資料庫」 | 舊版資料庫，執行 `seed.php --reset` 重建（會清掉所有資料） |

---

## 12. 更新到新版本

1. 關掉 worker 視窗。
2. 用新的 zip 覆蓋 `C:\xampp\htdocs\stock\` 和 `C:\xampp\stock_data\`。**`config.php` 和 `app.sqlite` 不在 zip 裡，會保留**。
3. 再執行一次 `C:\xampp\php\php.exe C:\xampp\stock_data\seed.php`：會自動補上新欄位，不會刪資料，也不會重建管理員。
4. 重新開 worker。瀏覽器按 Ctrl+F5 重新整理。

## 13. 備份

關掉 worker 後，複製 `C:\xampp\stock_data\config.php` 和 `app.sqlite` 兩個檔案。兩個要一起備份：沒有 `config.php` 裡的 `app_key`，資料庫裡的富果金鑰解不開。

---

## 給維護的人：產生 PDF 與打包 zip

這一段只在 Git 裡，PDF 不會放。在專案根目錄（需要 Git、Node.js、Python 3、Playwright 的 Chromium）：

```
cd tools && npm install && node make-pdf.js && cd ..
tools/make-zip.sh
tools/make-portable-zip.sh stockt teacher
```

`make-portable-zip.sh` 產生免安裝版 `dist/stockt.zip`：網站資料夾加上已建好的 `data/`，裡面有隨機 `app_key`、隨機檔名的資料庫、管理員和 10 組邀請碼，`force_market_open` 開啟。管理員密碼和邀請碼寫在 `dist/stockt-帳號.txt`，不放進 zip，另外交給老師。打包時會抓一次證交所 STOCK_DAY_ALL 放進資料庫（首頁跑馬燈，老師電腦不用網路），收盤日期寫在帳號檔；連不到證交所時用瀏覽器另存 `https://openapi.twse.com.tw/v1/exchangeReport/STOCK_DAY_ALL` 的 JSON，加 `--twse-json=檔案`。抓不到又沒檔案會停下來，加 `--allow-mock-ticker` 才會用模擬資料打包。`--market-hours` 會改成只在交易時間能下單。zip 最上層有「給老師的說明.txt」。

`make-pdf.js` 把這份 `INSTALL.md` 轉成 `dist/安裝手冊.pdf`（內嵌 Noto Sans TC 字型）。`make-zip.sh` 產生 `dist/StockT-日期.zip`：Git 追蹤的 `htdocs/`、`stock_data/`（程式、`schema.sql`、`config.example.php`）、`README.md` 加上 `安裝手冊.pdf`；不含 `.git`、`tests/`、`config.php`、資料庫或任何金鑰。改了 `INSTALL.md` 要先重產 PDF，否則 `make-zip.sh` 會停下來提醒。
