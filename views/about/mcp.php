<?php
$this->title = '使用 AI MCP';
$this->description = '把歐噴資料庫接進你的 AI，直接用問的查法律條文的各版本、修法歷程與議案。';
?>
<?= $this->partial('common/header', $this) ?>
<div class="main">
  <section class="page-hero">
    <div class="container container-sm">
      <div class="brand-name">
        LawTrace
      </div>
      <h2>
        使用 AI MCP
      </h2>
    </div>
  </section>
  <div class="main-content">
    <div class="container container-sm about-law-trace">
      <section class="concept">
        <h2 class="title">
          1. 先安裝歐噴資料庫 MCP
        </h2>
        <div class="desc">
          <p>MCP 是讓 AI 工具連上外部資料的方式。本站的法律條文、修法歷程與議案資料，都來自歐噴資料庫的立法院 API；在 Claude、ChatGPT、Gemini 或 Claude Code、Cursor 等工具裝好歐噴資料庫 MCP，AI 就能直接查同一份資料。</p>
          <p>安裝步驟依你用的工具不同，請照歐噴資料庫的串接指引操作：用歐噴帳號授權一次，不用處理 Token。</p>
          <p><a href="https://data.openfun.tw/mcp" target="_blank" rel="noopener">到歐噴資料庫 MCP 串接指引 ↗</a></p>
        </div>
      </section>
      <section class="concept">
        <h2 class="title">
          2. 裝好之後，可以這樣用
        </h2>
        <div class="desc">
          <ul>
            <li><b>看一部法律改了什麼</b>：「勞動基準法最近一次修正改了哪些條文？跟修正前比差在哪裡？」</li>
            <li><b>追一個條文的歷史</b>：「刑法第 185 條之 3 歷來修正過幾次？每次改了什麼？」</li>
            <li><b>看法案審到哪裡</b>：「第 11 屆有哪些立法委員提案修正個人資料保護法？目前在哪個階段？」可以再請 AI 整理各版本提案的差異。</li>
            <li><b>找修法時的討論</b>：「2025 年個人資料保護法修正，經濟委員會審查第 51 條之 1 時，委員和官員有哪些意見？」歐噴資料庫也有委員會的會議紀錄與發言，可以跟條文對照著看。</li>
            <li><b>跟預算一起看</b>：歐噴資料庫還有預算資料，例如「把個人資料保護法的修法進度，和個人資料保護委員會籌備處預算被凍結的情況一起整理」。</li>
          </ul>
          <p>AI 回答時會附上本站的頁面網址，可以點進來核對條文原文與修法歷程。</p>
        </div>
      </section>
      <section class="concept">
        <h2 class="title">
          使用前請知道
        </h2>
        <div class="desc">
          <ul>
            <li>AI 的整理可能遺漏或說錯，重要內容請回本站或全國法規資料庫核對條文原文。</li>
            <li>三讀通過後要等總統公布才生效，部分條文還有另訂的施行日期；請 AI 回答時說明是哪個版本、何時施行。</li>
            <li>MCP 只能查資料，不會修改任何資料；查詢次數受你的歐噴帳號額度限制。</li>
          </ul>
        </div>
      </section>
    </div>
  </div>
</div>
<?= $this->partial('common/footer') ?>
