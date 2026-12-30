<?php

class DiffHelper
{
    public static function getBillNosFromSource($id, $versions = [])
    {
        // 可來自 會議、審查報告、三讀版本、JOIN 平台眾開講
        //   會議：meet:{meet_id}:{law_id} Ex: meet:委員會-11-2-23-20:02017 
        //     因為一場會議可能有多個法案，需指定 law_id ，會抓取該會議的相關議案
        //   審查報告：bill:{billNo} Ex: bill:203110083270000
        //     審查報告會有關係議案
        //   三讀版本：version:{law_id}:{date} Ex: version:01254:2024-12-31
        //     三讀版本也會有完整關係議案
        //   JOIN 平台眾開講(policy)
        //     id 格式: {8hex}-{4hex}-{4hex}-{4hex}-{12hex}
        //     一個 policy 可能有多個法案，需指定 law_id
        $terms = explode(':', $id ?? '');
        $type = $terms[0];
        $obj = new StdClass;
        $obj->billNos = [];
        if ($type == 'meet') {
            $meet_id = $terms[1];
            if (!($terms[2] ?? false)) {
                throw new Exception("meet_id 必須指定 law_id");
            }
            $law_id = $terms[2];
            $ret = LYAPI::apiQuery("/meets/" . $meet_id, "抓取會議 {$meet_id} 資料");
            $obj->meet = $ret->data;
            $obj->version_id_input = sprintf("%s:%d-progress", $law_id, explode('-', $meet_id)[1]);
            foreach ($ret->data->議事網資料 ?? [] as $data) {
                foreach ($data->關係文書->議案 ?? [] as $bill) {
                    if (preg_match('#建請改交.*審查，請查照案#', $bill->標題 ?? '')) {
                        $ret2 = LYAPI::apiQuery("/bills/{$bill->議案編號}", "抓取議案 {$bill->議案編號} 資料");
                        foreach ($ret2->data->關連議案 ?? [] as $related_bill) {
                            $obj->billNos[] = $related_bill->議案編號;
                        }
                        continue;
                    }
                    if (!in_array($law_id, $bill->法律編號)) {
                        continue;
                    } 
                    $obj->billNos[] = $bill->議案編號;
                }
            }
        } elseif ('bill' == $type) {
            $billNo = $terms[1];
            $ret = LYAPI::apiQuery("/bills/" . $billNo, "抓取議案 {$billNo} 資料");
            $obj->bill = $ret->data ?? null;
            $obj->billNos[] = $billNo;
            foreach ($ret->data->關連議案 ?? [] as $bill) {
                $obj->billNos[] = $bill->議案編號;
            }
        } elseif ('version' == $type) {
            $law_id = $terms[1] ?? null;
            if (empty($law_id) or !($terms[2] ?? false)) {
                throw new Exception("version_id 必須指定 law_id 與日期");
            }
            $date = $terms[2];
            $obj->version_id_input = "{$law_id}:{$date}";
            $ret = LYAPI::apiQuery("/laws/{$law_id}/versions", "抓取法律 {$law_id} 版本");
            $hit_version = null;
            foreach ($ret->lawversions as $lawversion) {
                if ($lawversion->日期 == $date) {
                    $hit_version = $lawversion;
                    break;
                }
            }
            if (is_null($hit_version) or !($hit_version->歷程 ?? false)) {
                if (is_null($hit_version)) {
                    $hit_version = new StdClass;
                }
                if (!property_exists($hit_version, '歷程')) {
                    $hit_version->歷程 = null;
                }
                $ret = LYAPI::apiQuery("/laws/{$law_id}/progress", "抓取法律 {$law_id} 未議決進度");
                foreach ($ret->歷程 as $log) {
                    if (strpos($log->id, "三讀-") !== 0) {
                        continue;
                    }
                    $log_date = substr($log->id, strlen("三讀-"));
                    // TODO: 有多筆要挑日期最接近的
                    $hit_version->歷程 = $log->bill_log;
                    break;
                }
                if (is_null($hit_version->歷程)) {
                    // 找不到三讀的，可以先拿有「二讀(討論)」來頂一下
                    foreach ($ret->歷程 as $log) {
                        $last_bill_log = !empty($log->bill_log) ? $log->bill_log[count($log->bill_log) - 1] : null;
                        if (is_null($last_bill_log) or $last_bill_log->進度 != '二讀(討論)') {
                            continue;
                        }
                        $log_date = $last_bill_log->會議日期;
                        $hit_version->歷程 = $log->bill_log;
                        break;
                    }
                }
            }
            foreach ($hit_version->歷程 ?? [] as $record) {
                if (is_array($record->關係文書 ?? false)) {
                    foreach ($record->關係文書 as $bill) {
                        if ($bill->billNo ?? false) {
                            $obj->billNos[] = $bill->billNo;
                        }
                    }
                } else if ($record->關係文書->billNo ?? false) {
                    $obj->billNos[] = $record->關係文書->billNo;
                }
            }
        } elseif ('join-policy' == $type) {
            $policy_uid = $terms[1];
            if (!($terms[2] ?? false)) {
                throw new Exception("policy_uid 必須指定 law_id");
            }
            $obj->billNos[] = $policy_uid;
        }

        if ($versions) {
            $obj->billNos = array_values(array_unique(array_merge($obj->billNos, $versions)));
        } else {
            $obj->billNos = array_values(array_unique($obj->billNos));
        }
        return $obj;
    }

    public static function getVersionsFromBillNos($billnos, $source)
    {
        $obj = new StdClass;
        $obj->versions = [];
        $obj->bills = new StdClass;
        $obj->law_id = null;
        $obj->version_id_input = null;

        if (!count($billnos)) {
            throw new Exception("No bill found");
        }

        if (strpos($source, 'join-policy:') === 0) {
            $policy_uid = explode(':', $source)[1];
            $ret = PolicyAPI::apiQuery("/policy/show/{$policy_uid}", "抓取部預告版 {$policy_uid} 資料");
            $policy = $ret->data;
            $version_name = $policy->主協辦單位 . '部預告版本';
            $law_id = explode(':', $source)[2];
            $published_date = $policy->發布日期;
            $term = LyDateHelper::getTermViaDate($published_date);
            $comparison = $policy->對照表 ?? [];
            if (empty($comparison)) {
                throw new Exception("無部預告版對照表資料或因技術困難尚未解析出對照表資料<br>部預告版原始資料：https://join.gov.tw/policies/detail/{$policy_uid}");
            }

            if (property_exists($comparison[0], '現行法')) { //修正時有現行版本
                $obj->versions['現行版本'] = (object)[
                    'id' => '現行版本',
                    'title' => '現行版本',
                    'subtitle' => '',
                    'law_id' => $obj->law_id,
                    '原始資料' => 'https://www.ly.gov.tw/Pages/ashx/LawRedirect.ashx?CODE=' . $obj->law_id,
                    '議案編號' => '',
                    '對照表' => [],
                ];
            }
            $obj->versions[$policy_uid] = (object)[
                'id' => $policy_uid,
                'title' => $version_name,
                'subtitle' => LawHistoryHelper::getMinguoDateFormat2($published_date),
                '原始資料' => "https://join.gov.tw/policies/detail/{$policy_uid}",
                '提案單位' => $policy->主協辦單位,
                '對照表' => [],
            ];
            foreach ($comparison as $row) {
                //修正 keys: 現行法、說明、修正
                if (property_exists($row, '現行法')) {
                    $origin = str_replace("　", " ", $row->現行法);
                    $rule_no = explode(' ', $origin)[0];
                    $origin = mb_substr($origin, mb_strpos($origin, ' ') + 1);
                    $new = str_replace("　", " ", $row->修正);
                    $new = mb_substr($new, mb_strpos($new, ' ') + 1);

                    $obj->versions['現行版本']->{'對照表'}[$rule_no] = [
                        '條文' => $rule_no,
                        '內容' => $origin,
                        '說明' => '',
                    ];
                } else { //新法草案 keys: 條文、說明
                    $new = str_replace("　", " ", $row->條文);
                    $rule_no = explode(' ', $new)[0];
                    $new = mb_substr($new, mb_strpos($new, ' ') + 1);
                }
                $obj->versions[$policy_uid]->{'對照表'}[$rule_no] = [
                    '條文' => $rule_no,
                    '內容' => $new,
                    '說明' => $row->說明,
                ];
            }

            $obj->bills->{$version_name} = $policy;
            $obj->law_id = $law_id;
            $obj->version_id_input = sprintf("%s:%d-progress", $law_id, $term);

            return $obj;
        }

        $params = [];
        $params[] = 'output_fields=提案單位/提案委員';
        $params[] = 'output_fields=提案編號';
        $params[] = 'output_fields=法律編號';
        $params[] = 'output_fields=提案人';
        $params[] = 'output_fields=連署人';
        $params[] = 'output_fields=對照表';
        $params[] = 'output_fields=議案流程';
        $params[] = 'output_fields=議案狀態';
        $params[] = 'output_fields=屆';
        foreach ($billnos as $billno) {
            $params[] = '議案編號=' . $billno;
        }
        $url = '/bills?' . implode('&', $params);
        $bill_data = LYAPI::apiQuery($url, "抓取議案資料");
        $obj->versions['現行版本'] = (object)[
            'id' => '現行版本',
            'title' => '現行版本',
            'subtitle' => '',
            'law_id' => $obj->law_id,
            '原始資料' => 'https://www.ly.gov.tw/Pages/ashx/LawRedirect.ashx?CODE=' . $obj->law_id,
            '議案編號' => '',
            '對照表' => [], 
        ];
        // 如果沒指定 law_id ，則檢查最有可能的 law_id
        if (is_null($obj->law_id)) {
            $law_id_count = [];
            foreach ($bill_data->bills as $bill) {
                foreach ($bill->法律編號 ?? [] as $law_id) {
                    if (!array_key_exists($law_id, $law_id_count)) {
                        $law_id_count[$law_id] = 0;
                    }
                    $law_id_count[$law_id] ++;
                }
            }
            arsort($law_id_count);
            $obj->law_id = key($law_id_count);
            $obj->version_id_input = sprintf("%s:%d-progress", $obj->law_id, $bill->屆 ?? 0);
            $obj->versions['現行版本']->原始資料 = 'https://www.ly.gov.tw/Pages/ashx/LawRedirect.ashx?CODE=' . $obj->law_id;
            $obj->versions['現行版本']->law_id = $obj->law_id;
        }

        $is_3read = false;
        $rule_nos = [];
        $has_origin = false;
        $checked_billWord = [];
        foreach ($bill_data->bills as $bill) {
            if ($bill->提案編號 ?? false) {
                // 檢查提案編號重覆，處理像 201110067380000, 201110067380002, 201110067380003 這種情況
                if (array_key_exists($bill->提案編號, $checked_billWord)) {
                    continue;
                }
                $checked_billWord[$bill->提案編號] = true;
            }
            $version_id = $bill->議案編號;
            $version_data = (object)[
                'id' => $version_id,
                'title' => '',
                'subtitle' => '',
                '議案編號' => $bill->議案編號,
                '原始資料' => "https://ppg.ly.gov.tw/ppg/bills/{$bill->議案編號}/details",
                '提案編號' => $bill->提案編號 ?? null,
                '提案人' => $bill->提案人 ?? [],
                '提案單位' => $bill->{'提案單位/提案委員'} ?? '',
                '對照表' => [],
            ];

            if (!($bill->對照表 ?? false)) {
                continue;
            }

            $bill->對照表 = array_values(array_filter($bill->對照表, function($table){
                if (in_array($table->立法種類, [
                    '增訂條文名稱',
                    '修正名稱',
                ])) {
                    return false;
                }
                return true;
            }));

            if (empty($bill->對照表)) {
                continue;
            }

            if (count($bill->對照表) == 1) {
                $table = $bill->對照表[0];
                if (($table->law_id ?? false) and $table->law_id != $obj->law_id) {
                    continue;
                }
            } else {
                foreach ($bill->對照表 as $table) {
                    if (($table->law_id ?? null) == $obj->law_id) {
                        break;
                    }
                }
            }
            foreach ($table->rows ?? [] as $row) {
                $law_content_id = $row->law_content_id ?? null;
                if (($row->現行 ?? false) and property_exists($row, '修正')) {
                    $rule_no = explode('　', $row->現行)[0];
                    $origin = explode('　', $row->現行, 2)[1] ?? '';
                    $law_content_id = $row->law_content_id ?? null;
                    $new = explode('　', $row->修正, 2)[1] ?? '';
                } else if (($row->現行法 ?? false) and property_exists($row, '修正')) {
                    $rule_no = explode('　', $row->現行法)[0];
                    $origin = explode('　', $row->現行法, 2)[1] ?? '';
                    $new = explode('　', $row->修正, 2)[1] ?? '';
                } elseif ($row->增訂 ?? false) {
                    if ($row->條號 ?? false and strlen($row->條號) < 20) {
                        // 有條號以條號優先，但是有時條號有 bug 會錯誤，所以字數要小於 20
                        $rule_no = $row->條號;
                    } else {
                        $rule_no = explode('　', $row->增訂)[0];
                    }
                    $origin = '';
                    $new = explode('　', $row->增訂, 2)[1] ?? '';
                } elseif (property_exists($row, '現行') and $row->現行 == '' and property_exists($row, '修正')) {
                    $rule_no = $row->條號 ?? explode('　', $row->修正)[0];
                    $origin = '';
                    $new = explode('　', $row->修正, 2)[1] ?? '';
                } elseif (property_exists($row, '現行法') and trim($row->現行法) == '' and trim($row->修正 ?? '') != '') {
                    // 修正案審查報告中新增的條文（現行法欄空白）
                    $rule_no = ($row->條號 ?? false and strlen($row->條號) < 20) ? $row->條號 : explode('　', $row->修正)[0];
                    $origin = '';
                    $new = explode('　', $row->修正, 2)[1] ?? '';
                } elseif (property_exists($row, '修正') and trim($row->修正) == '' and trim($row->現行法 ?? '') == ''
                    and trim($row->{'審查會通過條文:備註'} ?? '') !== '' and ($row->條號 ?? false) and strlen($row->條號) < 20) {
                    // 修正案審查報告中「不予增訂」等沒有條文的列
                    $rule_no = $row->條號;
                    $origin = '';
                    $new = '';
                } elseif (property_exists($row, '增訂') and $row->增訂 == '' and property_exists($row, '審查會通過條文:備註')) {
                    if (strpos(trim($row->條號 ?? ''), '名稱：') === 0) {
                        $rule_no = '法律名稱';
                    } else {
                        $rule_no = explode('　', $row->條號 ?? '')[0];
                    }
                    $origin = '';
                    $new = '';
                } else {
                    continue;
                }

                $rule_no = trim($rule_no);

                // 審查報告的列：條號重複（保留送院會的列沒有審查會條號，常常重複）時加上列號區分，
                // 並記下「提案對應」，之後用來把各提案的條文對到審查報告的列
                if ($row->審查報告列號 ?? false) {
                    if (array_key_exists($rule_no, $version_data->對照表)) {
                        $existing = $version_data->對照表[$rule_no];
                        $row_has_text = trim(str_replace('　', '', $new)) !== '';
                        if ($row_has_text and ($existing['只有備註'] ?? false) and ($existing['審查報告列號'] ?? false)) {
                            // 先出現的是只有備註的列（不予採納、保留…），條號讓給有條文的這一列，先前那列改加列號
                            $renamed = "{$rule_no}（審查報告第{$existing['審查報告列號']}列）";
                            $table = [];
                            foreach ($version_data->對照表 as $k => $r) {
                                if ($k === $rule_no) {
                                    $r['條文'] = $renamed;
                                    $k = $renamed;
                                }
                                $table[$k] = $r;
                            }
                            $version_data->對照表 = $table;
                            foreach ($version_data->審查報告提案對應 ?? [] as $i => $pair) {
                                if ($pair[0] === $rule_no) {
                                    $version_data->審查報告提案對應[$i][0] = $renamed;
                                }
                            }
                        } else {
                            $rule_no = "{$rule_no}（審查報告第{$row->審查報告列號}列）";
                        }
                    }
                    if ($row->提案對應 ?? false) {
                        $version_data->審查報告提案對應[] = [$rule_no, $row->提案對應];
                    }
                }

                // 審查報告沒有條文內文（空白或只有條號），只有備註：「保留，送院會處理」「保留，送黨團協商」
                // 「維持現行條文」「不予增訂」等，沒有東西可比，前端不做 diff，直接顯示備註
                $note_only = false;
                $note = trim($row->{'審查會通過條文:備註'} ?? '');
                if ($note !== '' and trim(str_replace('　', '', $new)) === '') {
                    $new = "（{$note}）";
                    $note_only = true;
                }
                if (strpos($rule_no, '名稱：') === 0) {
                    $new = explode('：', $rule_no, 2)[1];
                    $rule_no = '法律名稱';
                    $note_only = false;
                }
                $obj->versions['現行版本']->{'對照表'}[$rule_no] = [
                    '條文' => $rule_no,
                    '內容' => $origin,
                    'law_content_id' => $law_content_id,
                    '說明' => '',
                ];
                if ($origin) {
                    $has_origin = true;
                }
                $version_data->對照表[$rule_no] = [
                    '條文' => $rule_no,
                    '內容' => $new,
                    '說明' => $row->說明 ?? '',
                    '只有備註' => $note_only,
                    '審查報告列號' => $row->審查報告列號 ?? null,
                ];
            }

            $version_data = self::getVersionDataFromBillData($version_data, $bill);
            $version_data->對照表 = array_values($version_data->對照表);
            $obj->versions[$version_id] = $version_data;
            $obj->bills->{$version_data->title} = $bill;

            foreach ($bill->議案流程 as $flow) {
                if (strpos($flow->狀態, '三讀') !== false) {
                    $is_3read = $flow->日期;
                    break;
                }
            }
        }
        self::alignByReviewReport($obj);
        $obj->versions['現行版本']->對照表 = array_values($obj->versions['現行版本']->對照表);
        if (!$has_origin) {
            unset($obj->versions['現行版本']);
        }

        // 如果歷程中有三讀的，把三讀內容也抓出來
        if ($is_3read) {
            $versions = LYAPI::apiQuery("/laws/{$obj->law_id}/versions", "抓取法律 {$obj->law_id} 版本");
            $hit_version = null;
            $hit_date = null;
            // 院會開好幾天時，議案流程三讀的日期是整場院會每一天（例：12-18、12-22、12-29），以對到的版本日期為三讀日
            foreach ($versions->lawversions as $version) {
                if (in_array($version->日期, $is_3read)) {
                    $hit_version = $version->版本編號;
                    $hit_date = $version->日期;
                    break;
                }
            }

            if (!is_null($hit_version)) {
                $contents = LYAPI::apiQuery("/law_versions/{$hit_version}/contents?版本追蹤=new", "抓取三讀版本條文 版本：{$hit_version}");
                $version_data = (object)[
                    'id' => '三讀版本',
                    'title' => '三讀版本',
                    'subtitle' => sprintf("%03d/%02d/%02d 三讀版本",
                        date('Y', strtotime($hit_date)) - 1911,
                        date('n', strtotime($hit_date)),
                        date('j', strtotime($hit_date))
                    ),
                    '議案編號' => '',
                    '原始資料' => "https://www.ly.gov.tw/Pages/ashx/LawRedirect.ashx?CODE={$obj->law_id}",
                    '對照表' => [],
                ];
                $obj->version_id_input = sprintf("%s:%s", $obj->law_id, $hit_date);
                foreach ($contents->lawcontents as $lawcontent) {
                    if ($lawcontent->內容 ?? false) {
                        $lawcontent->內容 = str_replace('　　', "\n", $lawcontent->內容);
                    }
                    if ($lawcontent->章名 ?? false) {
                        $chapter_parts = explode(' ', $lawcontent->章名, 2);
                        $rule_no = $chapter_parts[0];
                        $name = $chapter_parts[1] ?? '';
                        $version_data->對照表[$rule_no] = [
                            '條文' => $rule_no,
                            '內容' => $name,
                            '說明' => '',
                        ];
                    } else {
                        $rule_no = $lawcontent->條號;
                        $version_data->對照表[$rule_no] = [
                            '條文' => $rule_no,
                            '內容' => $lawcontent->內容,
                            '說明' => '',
                        ];
                    }
                }
                $version_data->對照表 = array_values($version_data->對照表);
                $obj->versions['三讀版本'] = $version_data;
            }
        }

        // 排序 現行 > 三讀 > 審查 > 行政 > 提案日期
        usort($obj->versions, function($a, $b) use ($source) {
            // 現行版本排最前
            if ($a->id == '現行版本') {
                return -1;
            }
            if ($b->id == '現行版本') {
                return 1;
            }

            // 三讀版本排第二
            if (strpos($a->title, '三讀') === 0) {
                return -1;
            }
            if (strpos($b->title, '三讀') === 0) {
                return 1;
            }

            // 如果是從議案編號來的，該議案編號的版本排第二
            if (strpos($source, 'bill:') === 0) {
                $billNo = explode(':', $source)[1];
                if ($a->議案編號 == $billNo) {
                    return -1;
                }
                if ($b->議案編號 == $billNo) {
                    return 1;
                }
            }

            // 審查報告排第三
            if ($a->title == '審查報告') {
                return -1;
            }
            if ($b->title == '審查報告') {
                return 1;
            }

            // 院版排第四
            if (preg_match('#院$#', $a->title) and !preg_match('#院$#', $b->title)) {
                return -1;
            }
            if (!preg_match('#院$#', $a->title) and preg_match('#院$#', $b->title)) {
                return 1;
            }

            // 最後依照提案日期排序
            return strtotime($a->date) - strtotime($b->date);
        });
        $obj->versions = array_values($obj->versions);

        $policy_comparison_data_arr = [];
        foreach ($obj->versions as $key => $version) {
            if (!str_contains($version->提案單位 ?? '', '行政院')) continue;
            if (is_null($policy_comparison_data = PolicyHelper::getPolicyComparison($obj->law_id, $version->議案編號))) continue;
            $policy_comparison_data_arr[$version->議案編號] = array_merge([$key], $policy_comparison_data);
        }
        foreach ($policy_comparison_data_arr as $bill_id => $policy_comparison_data) {
            [$key, $policy_version, $policy] = $policy_comparison_data;
            array_splice($obj->versions, $key + 1, 0, [$policy_version]);
            $obj->bills->{$policy_version->title} = $policy;
        }
        return $obj;
    }

    /**
     * 用審查報告的「提案對應」把各提案的條文對到審查報告的列
     * 例：審查報告第二條 = 葛如鈞版第二條 = 張嘉郡版第三條，張嘉郡版第三條就改放到「第二條」這一列，原條號記在「原條號」
     * 對齊後以審查報告的列順序當骨架排序（mergeRuleOrders）
     */
    public static function alignByReviewReport($obj)
    {
        $report = null;
        foreach ($obj->versions as $version) {
            if (!empty($version->審查報告提案對應)) {
                $report = $version;
                break;
            }
        }
        if (is_null($report)) {
            return;
        }
        $map = [];
        foreach ($report->審查報告提案對應 as list($key, $mapping)) {
            foreach ($mapping as $m) {
                $billNo = $m->議案編號 ?? null;
                if (!$billNo or $billNo == $report->id or !array_key_exists($billNo, $obj->versions)) {
                    continue;
                }
                foreach ($m->條號 ?? [] as $no) {
                    $nos = ('名稱' == $no) ? ['名稱', '法律名稱'] : [$no];
                    foreach ($nos as $no) {
                        if (!array_key_exists($no, $map[$billNo] ?? [])) {
                            $map[$billNo][$no] = $key;
                        }
                    }
                }
            }
        }
        unset($report->審查報告提案對應);
        if (!$map) {
            return;
        }
        $report->審查報告對齊 = true;

        foreach ($map as $billNo => $no_map) {
            $version = $obj->versions[$billNo];
            $rows = array_values($version->對照表);
            $new_rows = [];
            // 先放有對應的，再放沒對應的（沒對應的條號若跟審查報告的列撞到，另外標示）
            foreach ([true, false] as $mapped) {
                foreach ($rows as $row) {
                    $no = $row['條文'];
                    if (array_key_exists($no, $no_map) != $mapped) {
                        continue;
                    }
                    if ($mapped) {
                        $key = $no_map[$no];
                        if ($key != $no) {
                            $row['原條號'] = $no;
                        }
                    } else {
                        $key = $no;
                        if (array_key_exists($key, $new_rows)) {
                            $key = "{$no}（{$version->title}）";
                        }
                    }
                    $row['條文'] = $key;
                    if (array_key_exists($key, $new_rows)) {
                        // 同一提案有兩條以上對到審查報告同一列（例：第五條、第六條併成審查會一條）
                        $prev = $new_rows[$key];
                        $prev_no = $prev['原條號'] ?? $key;
                        $row_no = $row['原條號'] ?? $key;
                        $row['內容'] = "{$prev_no}　{$prev['內容']}\n\n{$row_no}　{$row['內容']}";
                        $row['說明'] = trim(($prev['說明'] ?? '') . "\n\n" . ($row['說明'] ?? ''));
                        $row['原條號'] = "{$prev_no}、{$row_no}";
                        $row['只有備註'] = false;
                    }
                    $new_rows[$key] = $row;
                }
            }
            // 維持原本的條文順序（合併後位置以第一條為準）
            $ordered = [];
            foreach ($rows as $row) {
                foreach ($new_rows as $key => $new_row) {
                    if (array_key_exists($key, $ordered)) {
                        continue;
                    }
                    $origin_nos = explode('、', $new_row['原條號'] ?? $new_row['條文']);
                    if (in_array($row['條文'], $origin_nos) or $new_row['條文'] == $row['條文']) {
                        $ordered[$key] = $new_row;
                        break;
                    }
                }
            }
            foreach ($new_rows as $key => $new_row) {
                if (!array_key_exists($key, $ordered)) {
                    $ordered[$key] = $new_row;
                }
            }
            $version->對照表 = array_values($ordered);
        }
    }

    public static function mergeVersionsToTable($versions, $choosed_versions, $base_version = null)
    {
        $ret = new StdClass;
        $ret->versions = new StdClass;
        $ret->choosed_version_ids = [];
        $rule_diffs = [];
        $rule_orders = [];
        $backbone_id = null;
        $first_version = null;
        foreach ($versions as $version) {
            $rule_order = [];
            $ret->versions->{$version->id} = (object)[
                'id' => $version->id,
                'title' => $version->title,
                'subtitle' => $version->subtitle,
                'party_img' => $version->party_img ?? null,
                '議案編號' => $version->議案編號 ?? null,
                '原始資料' => $version->原始資料,
                'article_numbers' => $version->article_numbers ?? [],
                'showed' => true,
                'first_version' => false,
            ];
            if ('現行版本' == $version->id) {
                // 現行版本一定要顯示，並在第一個
            } else if (count($choosed_versions) and !in_array($version->id, $choosed_versions)) {
                $ret->versions->{$version->id}->showed = false;
                continue;
            }
            if (!is_null($base_version) and $version->id == $base_version) {
                $ret->versions->{$version->id}->first_version = true;
                $first_version = $version->id;
            }
            $ret->choosed_version_ids[] = $version->id;

            foreach ($version->對照表 as $row) {
                $rule_no = $row['條文'];
                $rule_order[] = $rule_no;

                if (!array_key_exists($rule_no, $rule_diffs)) {
                    $rule_diffs[$rule_no] = (object)[
                        '條文' => $rule_no,
                        'versions' => new StdClass,
                    ];
                }
                $rule_diffs[$rule_no]->versions->{$version->id} = (object)[
                    '條文' => $rule_no,
                    '內容' => $row['內容'],
                    '說明' => $row['說明'],
                    '只有備註' => $row['只有備註'] ?? false,
                    '原條號' => $row['原條號'] ?? null,
                ];
            }
            $rule_orders[$version->id] = $rule_order;
            if ($version->審查報告對齊 ?? false) {
                $backbone_id = $version->id;
            }
        }
        $merged_order = self::mergeRuleOrders($rule_orders, $backbone_id);
        $sorted_rule_diffs = [];
        foreach ($merged_order as $rule_no) {
            $sorted_rule_diffs[$rule_no] = $rule_diffs[$rule_no];
        }
        $rule_diffs = $sorted_rule_diffs;
        $ret->rule_diffs = $rule_diffs;
        $ret->rule_diffs = array_values($ret->rule_diffs);

        if (!is_null($first_version)) {
            // 修改 choosed_versions，把 first_version 放到最前面
            $new_choosed_version_ids = [$first_version];
            foreach ($ret->choosed_version_ids as $version_id) {
                if ($version_id == $first_version) {
                    continue;
                }
                $new_choosed_version_ids[] = $version_id;
            }
            $ret->choosed_version_ids = $new_choosed_version_ids;
        } else {
            if (!empty($ret->choosed_version_ids)) {
                $ret->versions->{$ret->choosed_version_ids[0]}->first_version = true;
            }
        }

        return $ret;
    }

    public static function ruleNoToNumber($rule_no)
    {
        if (preg_match('#^第(.*)之(.*)條$#u', $rule_no, $matches)) {
            return LyTcToolkit::parseNumber($matches[1]) * 1000 + LyTcToolkit::parseNumber($matches[2]);
        }

        if (preg_match('#^第(.*)條$#u', $rule_no, $matches)) {
            return LyTcToolkit::parseNumber($matches[1]) * 1000;
        }

        if (preg_match('#^第(.*)條之([^第]*)(第.*項)?$#u', $rule_no, $matches)) {
            return LyTcToolkit::parseNumber($matches[1]) * 1000 + LyTcToolkit::parseNumber($matches[2]);
        }

        return 0;
        throw new Exception("Invalid rule_no: $rule_no");
    }

    /**
     * 把各版本的條文順序合併成一個順序
     * 有條號的條文一律照條號排（第十條之一排在第十條後）；名稱、章節等沒有條號的列，
     * 放在它在該版本裡下一個有條號的條文之前，同一位置有多列時照出現順序。
     * 版本照優先順序（三讀、審查報告…）看，先出現的位置為準；現行版本不一定照順序，最後才看。
     * 名稱列一律放最前面。
     * （原本用各版本兩兩投票排序，版本多、各版條號不同時不具遞移性，會排亂）
     */
    public static function mergeRuleOrders($rule_orders, $backbone_id = null)
    {
        if (array_key_exists('現行版本', $rule_orders)) {
            $current = $rule_orders['現行版本'];
            unset($rule_orders['現行版本']);
            $rule_orders['現行版本'] = $current;
        }
        if (!is_null($backbone_id) and array_key_exists($backbone_id, $rule_orders)) {
            // 有用審查報告對齊時，以審查報告的列順序為骨架，其他版本沒對到的列插在該版本前一條之後
            $merged = $rule_orders[$backbone_id];
            foreach ($rule_orders as $id => $rule_order) {
                if ($id == $backbone_id) {
                    continue;
                }
                $prev = null;
                foreach ($rule_order as $rule_no) {
                    if (in_array($rule_no, $merged)) {
                        $prev = $rule_no;
                        continue;
                    }
                    // 插在該版本前一條之後，再往後跳過條號比它小的條文；沒有前一條時照條號找位置
                    $number = self::ruleNoToNumber($rule_no);
                    $pos = is_null($prev) ? 0 : array_search($prev, $merged) + 1;
                    if ($number > 0) {
                        while ($pos < count($merged)) {
                            $next_number = self::ruleNoToNumber($merged[$pos]);
                            if (in_array($merged[$pos], $rule_order)) {
                                break;
                            }
                            if ($next_number == 0) {
                                if (!is_null($prev)) {
                                    break;
                                }
                            } elseif ($next_number > $number) {
                                break;
                            }
                            $pos ++;
                        }
                    }
                    array_splice($merged, $pos, 0, [$rule_no]);
                    $prev = $rule_no;
                }
            }
            return $merged;
        }
        $head = [];
        $numbered = [];
        $anchored = []; // 錨點條文 => [沒條號的列]
        $tail = [];
        $seen = [];
        foreach ($rule_orders as $rule_order) {
            $pending = [];
            foreach ($rule_order as $rule_no) {
                $number = self::ruleNoToNumber($rule_no);
                if ($number > 0) {
                    if (!array_key_exists($rule_no, $numbered)) {
                        $numbered[$rule_no] = $number;
                    }
                    foreach ($pending as $p) {
                        $anchored[$rule_no][] = $p;
                    }
                    $pending = [];
                    continue;
                }
                if (array_key_exists($rule_no, $seen)) {
                    continue;
                }
                $seen[$rule_no] = true;
                if (in_array($rule_no, ['名稱', '法律名稱'])) {
                    $head[] = $rule_no;
                    continue;
                }
                $pending[] = $rule_no;
            }
            foreach ($pending as $p) {
                $tail[] = $p;
            }
        }
        asort($numbered);
        $merged = $head;
        foreach ($numbered as $rule_no => $number) {
            foreach ($anchored[$rule_no] ?? [] as $p) {
                $merged[] = $p;
            }
            $merged[] = $rule_no;
        }
        return array_merge($merged, $tail);
    }

    public static function getVersionDataFromBillData($version_data, $bill)
    {
        $bill_process_date = $bill->議案流程[0]->日期[0] ?? null;
        if (is_array($bill->提案人 ?? null)) {
            $version_data->title = sprintf("%s等%d人",
                $bill->提案人[0],
                count($bill->提案人) + count($bill->連署人 ?? [])
            );
            $version_data->party_img = PartyHelper::getImageByTermAndName($bill->屆, $bill->提案人[0]);
            $date = strtotime($bill_process_date ?? '');
            $version_data->date = date('Y-m-d', $date);
            $version_data->subtitle = sprintf("%03d/%02d/%02d 提案版本",
                date('Y', $date) - 1911,
                date('n', $date),
                date('j', $date)
            );
        } elseif (strpos($bill->{'提案單位/提案委員'}, '本院') === 0 or
            preg_match('#委員會$#', $bill->{'提案單位/提案委員'})) {
            $version_data->title = '審查報告';
            $date = strtotime($bill_process_date ?? '');
            $committee = str_replace("本院", "", $bill->{'提案單位/提案委員'});
            $version_data->date = date('Y-m-d', $date);
            $version_data->subtitle = sprintf("%03d/%02d/%02d %s",
                date('Y', $date) - 1911,
                date('n', $date),
                date('j', $date),
                $committee
            );
        } else {
            $version_data->title = $bill->{'提案單位/提案委員'};
            $date = strtotime($bill_process_date ?? '');
            $version_data->date = date('Y-m-d', $date);
            $version_data->subtitle = sprintf("%03d/%02d/%02d",
                date('Y', $date) - 1911,
                date('n', $date),
                date('j', $date),
            );
        }
        $amendment = $bill->對照表 ?? [];
        $amendment = $amendment[0] ?? new stdClass();
        if (!empty((array)$amendment)) {
            $article_numbers = LawHistoryHelper::getArticleNumbers($amendment);
            $version_data->article_numbers = $article_numbers;
        }
        return $version_data;
    }
}
