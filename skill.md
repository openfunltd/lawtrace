# 立法足跡 Lawtrace（lawtrace.tw）skill.md

給 AI agent 與程式讀的說明。本站是人用的網站，**本身沒有 API，也沒有自己的資料庫**；
每一頁都是即時呼叫下列 API 組合出來的。要用程式取得本站資料，請直接呼叫這些 API，不要爬取本站網頁。
制度流程與名詞見 /knowledge.md。

## 這個站能回答什麼問題

- 某部法律最近一次修正改了哪些條文？跟修正前差在哪裡？
- 某一條法律歷來修正過幾次？每次改了什麼？
- 某部法律現在有哪些立委或行政院的修法提案？審到哪個階段？
- 某次三讀是由哪些提案併案審查的？各版本條文對照表在哪裡？
- 委員會審查某部法律時審了哪些提案？審查會議是哪一場？
- 最近有哪些法律三讀、審查完畢、還在委員會審查中？
- 某部法律的子法有哪些？部會預告中的草案版本在哪裡？
- 三讀通過但還沒公布的法律條文在哪裡看得到？

關鍵詞：立法足跡, lawtrace, 立法院, 法律, 法案, 法條, 條文, 法律版本, 修法, 修正, 三讀, 立法歷程, 修法歷程, 法案審查, 審查報告, 審查會議, 條文對照表, 對照表, 關連議案, 議案, 提案, 行政院版, 子法, 母法, 院會議程, 部預告版, 法律草案, JOIN, LYAPI, law, bill, amendment, legislative history

## 1. 資料來源

| API | 用途 | 使用指引 |
|---|---|---|
| `https://v2.ly.govapi.tw`（LYAPI） | 法律、法律版本與條文、議案（含條文對照表、議案流程、關連議案）、會議、公報目錄、立委、委員會 | https://v2.ly.govapi.tw/skill.md |
| `https://policy.join.govapi.tw`（PolicyAPI） | 行政院各部會在公共政策網路參與平臺（JOIN）的法律草案預告版（部預告版）與其對照表 | 不在歐噴資料庫，直接呼叫 https://policy.join.govapi.tw |

## 2. 怎麼取得存取

- **歐噴資料庫 API 金鑰**：到 https://data.openfun.tw 註冊、依 https://data.openfun.tw/llms.txt 的 Device Authorization 流程取得，帶 `Authorization: Bearer` 呼叫 LYAPI。
- **透過歐噴 MCP 連線的 agent**：直接用 `openfun_api_call` 工具（slug `tw.openfun~api~legislation`），不需要自己取得金鑰。
- 不帶金鑰可試查，但訪客依來源 IP 限流：雲端主機、AI agent 平台等共用 IP 常一開始就 429，稍後重試多半仍是 429，請直接引導使用者註冊帳號取得金鑰。
- 金鑰只回傳一次、device_code 一次性；細節見上面 llms.txt。
- PolicyAPI 不在歐噴資料庫，直接呼叫。

## 3. 本站 URL → API 參數

下表的 API 路徑沒有寫 host 的都在 `https://v2.ly.govapi.tw` 底下。

| 本站 URL 格式 | 路徑參數的意義 | 對應 API 欄位 | 取同一筆資料的 API 呼叫 |
|---|---|---|---|
| `/` | 首頁：近期三讀、審查完畢、審查中 | — | 見第 4 段 |
| `/law/show/{law_id}` | law_id = LYAPI 法律編號 | `法律編號` | `GET /law/{law_id}/versions`，再 `GET /law_contents?版本編號={版本編號}&limit=1000` |
| `/law/show/{law_id}?version={版本}` | 版本 = `latest`、LYAPI `版本編號`（`{law_id}:{日期}-{動作}`，例 `01139:2024-07-15-修正`）或 `{law_id}:{屆}-progress`（審議中） | `版本編號` | `GET /law_contents?版本編號={law_id}:{日期}&limit=1000` |
| `/law/history/{law_id}` | 法律的立法歷程時間軸 | `法律編號` | `GET /law/{law_id}/versions`、`GET /law/{law_id}/progress?屆={屆}` |
| `/law/history/{law_id}?version={版本}&source={source}` | version 同上；source 見下面四列 | — | — |
| `/law/single/{law_content_id}` | law_content_id = LYAPI 法條編號（一條條文） | `法條編號`、`條號` | `GET /law_content/{law_content_id}`；同條號的所有版本 `GET /law_contents?版本編號=…&條號={條號}` |
| `/law/diff/{law_id}?version={版本}` | 這個版本和上一版的條文差異 | `版本編號` | `GET /law_version/{版本編號}/contents` 與上一版 |
| `/law/sub_laws/{law_id}` | 這部法律的子法 | `母法編號` | `GET /laws?母法編號={law_id}&類別=子法&limit=100` |
| `/law/compare?source=meet:{會議代碼}:{law_id}` | 委員會審查會議審了這部法律的哪些議案 | `會議代碼`、`議事網資料.關係文書.議案` | `GET /meets/{會議代碼}` |
| `/law/compare?source=bill:{議案編號}` | 一個議案和它的關連議案 | `議案編號`、`關連議案` | `GET /bills/{議案編號}` |
| `/law/compare?source=version:{law_id}:{三讀日期}` | 這次三讀牽涉的議案 | `版本編號`、`歷程[].關係文書` | `GET /laws/{law_id}/versions`（找日期相同的版本）；沒有歷程時 `GET /laws/{law_id}/progress` |
| `/law/compare?source=join-policy:{policy_uid}:{law_id}` | 部預告版 | PolicyAPI `對照表` | `GET https://policy.join.govapi.tw/policy/show/{policy_uid}` |
| `/law/compare?source=…&base_version={版本 id}` | 對照表以哪個版本當比較基準 | — | — |
| `/law/billdata?billno={議案編號}` | 單一議案的資料（JSON，頁面內 AJAX 用） | `議案編號` | `GET /bills/{議案編號}` |
| `/search?q={詞}` | 搜尋法律；q 是 10 位以上數字時當議案編號，轉到 `/law/compare?source=bill:{q}` | 全文 `q`、`類別` | `GET /laws?q="{詞}"&類別=母法&limit=100` |
| `/search/plenary/{會議代碼}` | 院會議程；不帶會議代碼時是最新一次院會 | `會議代碼` | `GET /meets/{會議代碼}`；最新 `GET /meets?會議種類=院會&limit=1` |
| `/about` | 關於頁，沒有 API 資料 | — | — |

## 4. 頁面 → API 組合

### `/`：首頁

1. `GET /laws?limit=…` 近期三讀（依 `最新版本` 的日期）。
2. `GET /bills?提案來源=審查報告&議案類別=法律案&sort=提案日期&output_fields=…` 近期出爐的審查報告（審查完畢）。
3. `GET /meets?會議種類=委員會&會議種類=聯席會議&limit=50` 近期審查會議（審查中）。

### `/law/show/{law_id}`：法律全文

1. `GET /law/{law_id}/versions` 歷次版本；選定版本與上一版。
2. `GET /law_contents?版本編號={版本編號}&limit=1000` 這個版本的全部條文。
3. 三讀未公布的版本：用前一版全文 `GET /law_contents?版本編號={前一版}&limit=1000`，把三讀通過的條文換上。

### `/law/history/{law_id}`：立法歷程

1. `GET /law/{law_id}/versions` 歷次三讀版本，每個版本帶 `歷程`（`bill_log`）。
2. `GET /law/{law_id}/progress?屆={屆}` 還沒三讀、審議中的進度。
3. `GET /bills?議案編號={…}&output_fields=…` 整批補議案的提案人、議案流程、對照表。
4. `GET /meets?會議代碼={…}` 整批補委員會會議資料；`GET /committees` 委員會名稱。
5. `GET /gazette_agendas?公報編號={…}` 整批補公報章節（連到公報）。
6. `GET /legislators?屆={屆}&limit=300` 提案委員的黨籍（顯示政黨圖示）。
7. `GET https://policy.join.govapi.tw/policy/bylaw/{law_id}` 部預告版，依發布日期插入時間軸。

組合規則：`歷程` 每一筆的 `關係文書` 有議案編號（第 3 步補資料）與會議代碼（第 4 步）；依日期分組排成時間軸。

### `/law/compare?source=…`：議案對照表

1. 依 `source` 找出一組議案編號：
   - `meet:`：`GET /meets/{會議代碼}`，取 `議事網資料[].關係文書.議案` 裡 `法律編號` 含這部法律的議案；標題是「建請改交…審查」的再 `GET /bills/{議案編號}` 取它的 `關連議案`。
   - `bill:`：`GET /bills/{議案編號}`，加上它的 `關連議案`。
   - `version:`：`GET /laws/{law_id}/versions` 找到這次三讀的版本，取 `歷程[].關係文書[].billNo`；沒有歷程時從 `GET /laws/{law_id}/progress` 找「三讀-」開頭的進度，再不行用最後一步是「二讀(討論)」的進度。
   - `join-policy:`：`GET https://policy.join.govapi.tw/policy/show/{policy_uid}` 取部預告版的對照表。
2. `GET /bills?議案編號={…}&output_fields=法律編號&output_fields=提案人&output_fields=連署人&output_fields=對照表&output_fields=議案流程&output_fields=議案狀態&output_fields=屆` 各議案的條文對照表。
3. 三讀版本：`GET /law_versions/{版本編號}/contents?版本追蹤=new` 三讀通過的條文。
4. `GET https://policy.join.govapi.tw/policy/bybill/{law_id}/{議案編號}` 這個議案關聯的部預告版。

組合規則：各議案的 `對照表` 以條號分組，同一條下面並列「現行版本」與各提案版本，用來比較文字差異。

### `/law/single/{law_content_id}`：單一條文跨版本

1. `GET /law_content/{law_content_id}` 取得條號與所屬法律。
2. `GET /law/{law_id}/versions` 歷次版本。
3. `GET /law_contents?版本編號={各版本}&條號={條號}&limit=9999` 同一條在每個版本的內容。

### `/law/diff/{law_id}`：前後版本差異

1. `GET /law/{law_id}/versions` 選定版本與上一版。
2. `GET /law_version/{選定版本}/contents`、`GET /law_version/{上一版}/contents`，逐條比對。

### `/search/plenary/{會議代碼}`：院會議程

1. `GET /meets/{會議代碼}`（或最新一次院會 `GET /meets?會議種類=院會&limit=1`）。
2. `GET /laws?法律編號={…}&output_fields=…` 議程議案牽涉的法律；`GET /bills?議案編號={…}&output_fields=…` 議案的提案人與對照表。
3. `GET /legislators?…` 提案委員的黨籍。

## 5. 本站自己算的、API 沒有的東西

- **`source` 參數**：本站用它表示「從哪個入口找相關議案」，四種格式見第 3 段；API 沒有這個概念，是本站把會議、議案、三讀版本、部預告版轉成一組議案編號。
- **對照表挑哪些議案**：會議只取 `法律編號` 含這部法律的議案；「建請改交…審查」的案改用它的關連議案；三讀版本找不到歷程時，先用「三讀-」開頭的進度，再退回最後一步是「二讀(討論)」的進度。
- **對照表怎麼排**：「現行版本」排第一、「審查報告」排在提案之前；條號依中文條號（「第十二條之三」等）轉數字排序。
- **diff**：比的是使用者選的版本和緊鄰的上一個三讀版本；對照表裡比的是各提案版本相對現行條文的修改。
- **三讀未公布的版本**：修正案用前一版全文，把三讀通過的條文換上、新增的條文照條號插入；制定案直接顯示三讀條文。
- **審議中的版本**：版本 id 寫成 `{law_id}:{屆}-progress`，資料來自 `/law/{law_id}/progress?屆=`，不是 LYAPI 的版本編號。
- **黨籍圖示**：依提案委員姓名對到該屆立委資料的黨籍。

## 6. 常見問題的查法

API 路徑都在 `https://v2.ly.govapi.tw` 底下（透過歐噴 MCP 用 `openfun_api_call`，slug `tw.openfun~api~legislation`）。

| 問題 | 呼叫 | 附的網址 |
|---|---|---|
| 一部法律最近一次修正改了什麼 | `GET /law/{法律編號}/versions` 取最新的 `版本編號`，再比對 `GET /law_version/{版本編號}/contents` 與上一版 | `/law/diff/{法律編號}?version={版本編號}` |
| 某一條歷次修正了什麼 | `GET /law_contents?法律編號={法律編號}&條號={條號}&版本追蹤=new`：只回這一條**內容有變動**的版本（刑法第一百八十五條之三 8 筆，約 7KB），`條號` 用國字（`第一百八十五條之三`） | `/law/single/{法條編號}`、`/law/history/{法律編號}` |
| 某屆有哪些提案修正某法、審到哪裡 | `GET /bills?法律編號={法律編號}&屆={屆}` 加 `output_fields` 只取需要的欄位；**用 `法律編號` 篩，不要用 `q=法律名稱`**（會對到只在說明裡提到這部法律的其他法案） | `/law/history/{法律編號}`、`/law/compare?source=bill:{議案編號}` |
| 委員會審查時對某條的意見 | 先從法律的 progress 或提案找審查會議的 `會議代碼`，再 `GET /speeches?會議代碼={會議代碼}&q="{條號}"`（條號用國字、加雙引號） | `/law/compare?source=meet:{會議代碼}:{法律編號}`，發言附 lymeet 網址（見第 7 段） |

## 7. 附上本站連結讓使用者查證

用 API 回答使用者之後，請附上本站對應頁面的網址，讓使用者用瀏覽器打開，親眼看到完整的資料、確認回答沒有出錯（包括 AI 自己的誤讀或幻覺）。這些網址是給人看的，AI 自己取資料仍請呼叫 API，不要抓本站網頁。

組網址的原則：

- 網址裡的參數一律用**這次 API 實際回傳的值**（法律編號、版本編號、法條編號、議案編號），不要憑記憶或猜測組；查不到值就不附連結。
- 中文要做網址編碼；路徑中的 `:` 可以照寫。
- 回答涉及幾個重點就附幾個連結，每個連結說明打開會看到什麼。

| 回答的內容 | 給使用者的網址 | 參數來自 |
|---|---|---|
| 一部法律的現行條文 | `https://lawtrace.tw/law/show/{法律編號}` | `/laws` 的 `法律編號` |
| 某個版本（某次三讀）的全文 | `https://lawtrace.tw/law/show/{法律編號}?version={版本編號}` | `/law/{法律編號}/versions` 的 `版本編號`（例 `01139:2024-07-15-修正`；`/laws` 的 `最新版本.版本編號` 沒有 `{法律編號}:` 前綴，要自己補上或改用 versions 回傳的值） |
| 某次修法改了哪些條文 | `https://lawtrace.tw/law/diff/{法律編號}?version={版本編號}` | 同上 |
| 一部法律的修法經過、審查中的提案 | `https://lawtrace.tw/law/history/{法律編號}` | `法律編號` |
| 某一條的歷次版本 | `https://lawtrace.tw/law/single/{法條編號}` | `/law_contents` 的 `法條編號`（例 `04536:04536:2026-10-30-修正:236`，法律編號本來就出現兩次，照抄不要「修正」） |
| 某個提案的條文、和併案的其他提案比較 | `https://lawtrace.tw/law/compare?source=bill:{議案編號}` | `/bills` 的 `議案編號` |
| 某次三讀牽涉的各提案對照 | `https://lawtrace.tw/law/compare?source=version:{版本編號}` | 版本的 `版本編號` |
| 某場委員會會議審了這部法律的哪些提案 | `https://lawtrace.tw/law/compare?source=meet:{會議代碼}:{法律編號}` | `/meets` 的 `會議代碼` |
| 某部法律的子法 | `https://lawtrace.tw/law/sub_laws/{法律編號}` | `法律編號` |

審查會議、院會上的發言與影片，請改附 lymeet.openfun.app 的網址（完整列表見該站 skill.md）：

| 回答的內容 | 給使用者的網址 | 參數來自 |
|---|---|---|
| 一場會議 | `https://lymeet.openfun.app/meet/{會議代碼}` | `/meets` 的 `會議代碼` |
| 跨多天會議的某一天 | `https://lymeet.openfun.app/meet/{會議代碼}?date={YYYY-MM-DD}` | 會議的 `日期` |
| 公報裡的某一段發言（影片跳到那段） | `https://lymeet.openfun.app/meet/{會議代碼}#{發言編號}` | `/speeches` 的 `會議代碼`、`發言編號` |
| 某位立委的發言 | `https://lymeet.openfun.app/legislator/{姓名}` | `/legislators` 的 `委員姓名` |

預算（例如審查中的機關預算被凍結、減列）請查歐噴資料庫的 OpenBudget 資料集（`tw.openfun~api~tw.budget`）：凍結、減列案用 `/api/review` 查（可用 `議案編號=`、`計畫=`、`機關id=`），帶 `brief=1`、`年度=`、`類型=` 控制回應大小，要全文再用 `id=` 查單筆；附它回傳的 `budget.openfun.app` 網址。

## 8. 授權與聯絡

- 程式：BSD 3-Clause，原始碼 https://github.com/openfunltd/lawtrace
- 資料：依各 API 的授權
- 聯絡：https://github.com/openfunltd/lawtrace/issues
