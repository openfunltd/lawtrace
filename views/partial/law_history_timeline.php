<?php
?>
<div class="timeline">
<?php foreach ($this->history_group->timeline ?? [] as $timeline_node) { ?>
    <div class="timeline-item">
      <div class="item-head">
        <span class="title"><?= $this->escape($timeline_node->進度) ?></span>
        <small><?= $this->escape($timeline_node->會議民國日期) ?></small>
        <?php if (($timeline_node->items[0]->is_meet ?? false) and property_exists($timeline_node->items[0], 'ppg_url')) { ?>
          <a href="<?= $this->escape($timeline_node->items[0]->ppg_url) ?>" target="_blank">
            原始資料
            <i class="bi bi-box-arrow-up-right"></i>
          </a>
          <?php if ($timeline_node->items[0]->meet_id ?? false) { /* lymeet 會議頁：逐字稿、影片、公報（LYAPI 找得到這場會議才有 ppg_url，才會到這裡） */ ?>
          <a href="https://lymeet.openfun.app/meet/<?= rawurlencode($timeline_node->items[0]->meet_id) ?>" target="_blank">
            會議逐字稿
            <i class="bi bi-box-arrow-up-right"></i>
          </a>
          <?php } ?>
        <?php } elseif ($timeline_node->進度 == '咨請公布' and ($timeline_node->items[0]->網址 ?? false)) { ?>
          <a href="<?= $this->escape($timeline_node->items[0]->網址) ?>" target="_blank">
            原始資料
            <i class="bi bi-box-arrow-up-right"></i>
          </a>
        <?php } ?>
      </div>
      <?php if ($timeline_node->進度 == '咨請公布') { ?>
        <?php /* 三讀後立法院發文咨請總統公布：發文字號、公布狀態（例：不副署未公布；正常公布的沒有）、三讀通過條文 */ ?>
        <?php $history = $timeline_node->items[0]; ?>
        <div class="item-body">
          <?php if ($history->發文字號 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">發文字號</div>
              <div class="card-right"><?= $this->escape($history->發文字號) ?></div>
            </div>
          <?php } ?>
          <?php if ($history->公布狀態 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">公布狀態</div>
              <div class="card-right"><?= $this->escape($history->公布狀態) ?></div>
            </div>
          <?php } ?>
          <?php if ($history->三讀通過條文 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">三讀通過條文</div>
              <div class="card-right">
                <a href="<?= $this->escape($history->三讀通過條文) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                  下載
                  <i class="bi bi-download"></i>
                </a>
              </div>
            </div>
          <?php } ?>
        </div>
      <?php } elseif ($timeline_node->進度 == '總統公布') { ?>
        <?php /* 總統公布：總統令字號、總統府公報（資料來自歐噴資料庫「總統令」） */ ?>
        <div class="item-body">
          <?php foreach ($timeline_node->items as $history) { ?>
            <div class="history-card">
              <div class="card-left">總統令</div>
              <div class="card-right">
                <?= $this->escape($history->總統令字號 ?? '（無字號）') ?>
                <?php if ($history->公報網址 ?? false) { ?>
                  <a href="<?= $this->escape($history->公報網址) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                    總統府公報
                    <i class="bi bi-box-arrow-up-right"></i>
                  </a>
                <?php } ?>
              </div>
            </div>
          <?php } ?>
        </div>
      <?php } elseif ($timeline_node->進度 == '覆議') { ?>
        <?php /* 行政院移請覆議：覆議範圍、被覆議的咨請公布、院會處理日期、結果（資料有寫才有） */ ?>
        <?php $history = $timeline_node->items[0]; ?>
        <div class="item-body">
          <div class="history-card">
            <div class="card-left">覆議範圍</div>
            <div class="card-right"><?= $this->escape($history->覆議範圍 ?? '') ?></div>
          </div>
          <?php if ($history->被覆議發文字號 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">咨請公布字號</div>
              <div class="card-right"><?= $this->escape($history->被覆議發文字號) ?></div>
            </div>
          <?php } ?>
          <?php if ($history->表決日期 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">院會處理</div>
              <div class="card-right"><?= $this->escape(LawHistoryHelper::getMinguoDateFormat2($history->表決日期)) ?></div>
            </div>
          <?php } ?>
          <?php if ($history->覆議結果 ?? false) { ?>
            <div class="history-card">
              <div class="card-left">覆議結果</div>
              <div class="card-right"><?= $this->escape($history->覆議結果) ?></div>
            </div>
          <?php } ?>
          <?php $docs = is_array($history->關係文書 ?? null) ? $history->關係文書 : []; ?>
          <?php if ($docs) { ?>
            <div class="history-card">
              <div class="card-left">覆議案</div>
              <div class="card-right">
                <?php foreach ($docs as $doc) { ?>
                  <a href="https://ppg.ly.gov.tw/ppg/bills/<?= urlencode($doc->billNo ?? '') ?>/details" target="_blank" class="btn btn-sm btn-outline-primary">
                    <?= $this->escape($doc->billNo ?? '') ?>
                    <i class="bi bi-box-arrow-up-right"></i>
                  </a>
                <?php } ?>
              </div>
            </div>
          <?php } ?>
        </div>
      <?php } elseif (in_array($timeline_node->進度, ['一讀', '部預告版發布', '撤案'])) { ?>
        <div class="item-body">
          <div class="history-grid">
            <div class="grid-head">
              相關議案及其提案之條文 (共 <?= count($timeline_node->items) ?> 案)
              <i class="bi bi-chevron-up icon"></i>
            </div>
            <div class="grid-body">
              <?php foreach ($timeline_node->items as $history) { ?>
                <div class="grid-row">
                  <div class="party-img">
                    <?php if (property_exists($history, 'party_img_path')) { ?>
                      <img width="16" height="16" src="<?= $history->party_img_path ?>">
                    <?php } ?>
                  </div>
                  <div class="party"><?= $this->escape($history->proposers_str ?? $history->主提案 ?? '') ?></div>
                  <div class="sections">
                    <?php if (property_exists($history, '該提案最新狀態') and $history->該提案最新狀態 == '撤案') { ?>
                      （已撤案）
                    <?php } ?>
                    <?php if ($history->direct_second_reading_status ?? null) { ?>
                      （逕付二讀）
                    <?php } ?>
                    <?php if (property_exists($history, 'article_numbers')) { ?>
                      第 <?= implode(', ', ($history->article_numbers)) ?> 條
                    <?php } ?>
                  </div>
                  <?php if (property_exists($history, 'ppg_url') or property_exists($history, 'compare_url')) { ?>
                    <div class="details">
                      <a href="<?= $this->escape($history->compare_url)?>" target="_blank">
                        議案詳細資訊
                        <i class="bi bi-arrow-right"></i>
                      </a>
                    </div>
                  <?php } elseif (property_exists($history, 'related_doc_url')) { ?>
                    <div class="details">
                      <a href="<?= $this->escape($history->related_doc_url)?>" target="_blank">
                        議案關係文書
                        <i class="bi bi-arrow-right"></i>
                      </a>
                    </div>
                  <?php } ?>
                </div>
              <?php } ?>
            </div>
          </div>
        </div>
      <?php } elseif ($timeline_node->items[0]->is_meet or ($timeline_node->items[0]->is_incidental_resolution ?? false)) { ?>
        <div class="item-body">
          <?php $history = $timeline_node->items[0]; ?>
          <?php if (property_exists($history, 'convener')) { ?>
            <div class="history-card">
              <div class="card-left">
                召集人
              </div>
              <div class="card-right">
                <img width="16" height="16" src="<?= $this->escape($history->convener_party_img_path) ?>">
                <?= $this->escape($history->convener) ?>
              </div>
            </div>
          <?php } ?>
          <?php if (property_exists($history, 'meet_committees')) { ?>
            <div class="history-card">
              <div class="card-left">
                委員會
              </div>
              <div class="card-right">
                <?= nl2br($this->escape(implode("\n", $history->meet_committees))) ?>
              </div>
            </div>
          <?php } ?>
          <?php if (property_exists($history, 'review_report_doc')) { ?>
            <div class="history-card">
              <div class="card-left">審查報告</div>
              <div class="card-right">
                <a href="<?= $this->escape($history->review_report_doc) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                  下載
                  <i class="bi bi-download"></i>
                </a>
              </div>
            </div>
          <?php } ?>
          <?php if (property_exists($history, 'gazette_ppg_url')) { ?>
            <div class="history-card">
              <div class="card-left">
                公報位置
              </div>
              <div class="card-right">
                <?= $this->escape($history->立法紀錄) ?>
                <div class="hostory-rec">
                  <?php if (mb_strpos($history->進度, '委員會') !== false and property_exists($history, 'agenda_id')) { ?>
                  <a class="btn btn-sm btn-outline-primary"
                    href="https://lyzer.tw/gazettes/<?= $history->agenda_id ?>/"
                    target="_blank"
                  >
                    LYZER AI 公報摘要
                    <i class="bi bi-box-arrow-up-right"></i>
                  </a>
                  <?php } ?>
                  <?php
                    // 先開 lydata 的公報閱讀器（go.html 把立法紀錄的印刷頁碼換成那一頁），那冊還沒轉好時轉到立法院公報網頁
                    $gazette_href = $history->gazette_ppg_url;
                    $gazette_gid = $history->gazette_id ?? $history->公報編號 ?? '';
                    if (preg_match('#^\d{7,8}$#', (string)$gazette_gid)) {
                        $gazette_page = preg_match('#\s(\d+)(?:-\d+)?頁#u', (string)($history->立法紀錄 ?? ''), $gm) ? intval($gm[1]) : 0;
                        $gazette_href = 'https://lydata.ronny-s3.click/gazette-reader/go.html?' . http_build_query(array_filter([
                            'g' => $gazette_gid, 'p' => $gazette_page ?: null, 'f' => $history->gazette_ppg_url,
                        ]));
                    }
                  ?>
                  <a class="btn btn-sm btn-outline-primary"
                    href="<?= $this->escape($gazette_href) ?>" target="_blank">
                    公報閱讀器
                    <i class="bi bi-box-arrow-up-right"></i>
                  </a>
                </div>
              </div>
            </div>
          <?php } ?>
        </div>
      <?php } ?>
    </div>
  <?php } ?>
</div>
