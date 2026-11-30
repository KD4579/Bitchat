<?php
if ($f == 'trdc_rewards') {
    if (!Wo_IsAdmin()) {
        $data = array('status' => 403, 'message' => 'Unauthorized');
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    $data = array('status' => 200);

    // Save master switch
    if (isset($_POST['trdc_creator_rewards_enabled'])) {
        Wo_SaveConfig('trdc_creator_rewards_enabled', ($_POST['trdc_creator_rewards_enabled'] == '1') ? '1' : '0');
    }

    // Save boost settings
    if (isset($_POST['trdc_boost_cost_usd'])) {
        Wo_SaveConfig('trdc_boost_cost_usd', max(0.001, floatval($_POST['trdc_boost_cost_usd'])));
    }
    // Boost tiers: [{hours, usd, on}], validated and de-duplicated by hours
    if (isset($_POST['trdc_boost_tiers'])) {
        $in = json_decode($_POST['trdc_boost_tiers'], true);
        $clean = array();
        if (is_array($in)) {
            foreach ($in as $t) {
                $h = intval(isset($t['hours']) ? $t['hours'] : 0);
                $u = round(floatval(isset($t['usd']) ? $t['usd'] : 0), 4);
                if ($h >= 1 && $h <= 8760 && $u >= 0.0001 && $u <= 100 && !isset($clean[$h])) {
                    $clean[$h] = array('hours' => $h, 'usd' => $u, 'on' => !empty($t['on']) ? 1 : 0);
                }
            }
        }
        ksort($clean);
        $clean = array_slice(array_values($clean), 0, 20);
        if (!empty($clean)) {
            Wo_SaveConfig('trdc_boost_tiers', json_encode($clean));
        } else {
            $data = array('status' => 400, 'message' => 'Add at least one valid boost tier (1-8760 hours, $0.0001-$100).');
        }
    }
    if (isset($_POST['trdc_boost_race_enabled'])) {
        Wo_SaveConfig('trdc_boost_race_enabled', ($_POST['trdc_boost_race_enabled'] == '0') ? '0' : '1');
    }
    if (isset($_POST['trdc_boost_max_extra_usd'])) {
        Wo_SaveConfig('trdc_boost_max_extra_usd', max(0, min(1000, round(floatval($_POST['trdc_boost_max_extra_usd']), 2))));
    }
    if (isset($_POST['trdc_boost_min_topup_usd'])) {
        Wo_SaveConfig('trdc_boost_min_topup_usd', max(0.0001, round(floatval($_POST['trdc_boost_min_topup_usd']), 4)));
    }
    if (isset($_POST['trdc_boost_max_active'])) {
        Wo_SaveConfig('trdc_boost_max_active', max(1, min(100, intval($_POST['trdc_boost_max_active']))));
    }
    if (isset($_POST['trdc_boost_promo_label'])) {
        Wo_SaveConfig('trdc_boost_promo_label', mb_substr(trim(strip_tags($_POST['trdc_boost_promo_label'])), 0, 40));
    }
    if (isset($_POST['trdc_boost_promo_ends'])) {
        $d = trim($_POST['trdc_boost_promo_ends']);
        Wo_SaveConfig('trdc_boost_promo_ends', preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '');
    }
    if (isset($_POST['trdc_boost_enabled'])) {
        Wo_SaveConfig('trdc_boost_enabled', ($_POST['trdc_boost_enabled'] == '0') ? '0' : '1');
    }
    // trdc_boost_cost is now only a minimum TRDC charge (0 = none)
    if (isset($_POST['trdc_boost_cost'])) {
        Wo_SaveConfig('trdc_boost_cost', max(0, floatval($_POST['trdc_boost_cost'])));
    }
    if (isset($_POST['trdc_boost_duration_hours'])) {
        Wo_SaveConfig('trdc_boost_duration_hours', max(1, intval($_POST['trdc_boost_duration_hours'])));
    }

    // Save tip settings
    if (isset($_POST['trdc_tip_enabled'])) {
        Wo_SaveConfig('trdc_tip_enabled', ($_POST['trdc_tip_enabled'] == '1') ? '1' : '0');
    }
    if (isset($_POST['trdc_tip_amounts'])) {
        // Sanitize: only allow comma-separated numbers
        $amounts = preg_replace('/[^0-9.,]/', '', $_POST['trdc_tip_amounts']);
        Wo_SaveConfig('trdc_tip_amounts', $amounts);
    }
    if (isset($_POST['trdc_tip_custom_enabled'])) {
        Wo_SaveConfig('trdc_tip_custom_enabled', ($_POST['trdc_tip_custom_enabled'] == '1') ? '1' : '0');
    }

    // Save weekly digest settings
    if (isset($_POST['weekly_digest_enabled'])) {
        Wo_SaveConfig('weekly_digest_enabled', ($_POST['weekly_digest_enabled'] == '1') ? '1' : '0');
    }
    if (isset($_POST['weekly_digest_day'])) {
        Wo_SaveConfig('weekly_digest_day', max(0, min(6, intval($_POST['weekly_digest_day']))));
    }

    // Save trading signals settings
    if (isset($_POST['trading_signals_enabled'])) {
        Wo_SaveConfig('trading_signals_enabled', ($_POST['trading_signals_enabled'] == '1') ? '1' : '0');
    }
    if (isset($_POST['trading_signals_pairs'])) {
        $pairs = preg_replace('/[^A-Za-z0-9\/,]/', '', $_POST['trading_signals_pairs']);
        Wo_SaveConfig('trading_signals_pairs', $pairs);
    }

    // Save creator badge settings
    if (isset($_POST['creator_badge_mode'])) {
        $mode = in_array($_POST['creator_badge_mode'], array('trdc', 'engagement')) ? $_POST['creator_badge_mode'] : 'trdc';
        Wo_SaveConfig('creator_badge_mode', $mode);
    }
    if (!empty($_POST['creator_badge_thresholds'])) {
        $thresholds = json_decode($_POST['creator_badge_thresholds'], true);
        if (is_array($thresholds)) {
            // Sanitize each tier
            $clean = array();
            foreach ($thresholds as $lvl => $t) {
                $lvl = intval($lvl);
                if ($lvl < 1 || $lvl > 10) continue;
                $clean[$lvl] = array(
                    'min' => max(0, floatval($t['min'] ?? 0)),
                    'rank' => substr(preg_replace('/[^A-Za-z0-9 ]/', '', $t['rank'] ?? 'Tier'), 0, 20),
                    'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $t['color'] ?? '') ? $t['color'] : '#666',
                    'bg' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $t['bg'] ?? '') ? $t['bg'] : '#f0f0f0'
                );
            }
            if (!empty($clean)) {
                Wo_SaveConfig('creator_badge_thresholds', json_encode($clean));
            }
        }
    }

    // Save token gate settings
    if (isset($_POST['trdc_gate_enabled'])) {
        Wo_SaveConfig('trdc_gate_enabled', ($_POST['trdc_gate_enabled'] == '1') ? '1' : '0');
    }
    if (isset($_POST['trdc_gate_default_amount'])) {
        Wo_SaveConfig('trdc_gate_default_amount', max(0, floatval($_POST['trdc_gate_default_amount'])));
    }
    if (isset($_POST['trdc_gate_amounts'])) {
        $gateAmounts = preg_replace('/[^0-9.,]/', '', $_POST['trdc_gate_amounts']);
        Wo_SaveConfig('trdc_gate_amounts', $gateAmounts);
    }

    // Save reward engine configs (new engine)
    if (!empty($_POST['reward_configs']) && function_exists('Wo_UpdateRewardConfig')) {
        $configs = json_decode($_POST['reward_configs'], true);
        if (is_array($configs)) {
            foreach ($configs as $cfg) {
                if (empty($cfg['key'])) continue;
                Wo_UpdateRewardConfig($cfg['key'], array(
                    'enabled'        => isset($cfg['enabled']) ? intval($cfg['enabled']) : 0,
                    'reward_amount'  => isset($cfg['amount']) ? floatval($cfg['amount']) : 0,
                    'max_per_day'    => isset($cfg['max_per_day']) ? intval($cfg['max_per_day']) : 0,
                    'cooldown_hours' => isset($cfg['cooldown_hours']) ? intval($cfg['cooldown_hours']) : 0
                ));
            }
        }
    }

    // Backwards compat: old milestone format
    if (isset($_POST['trdc_reward_milestones'])) {
        $milestones = json_decode($_POST['trdc_reward_milestones'], true);
        if (is_array($milestones)) {
            $clean = array();
            foreach ($milestones as $key => $val) {
                $cleanKey = preg_replace('/[^a-z0-9_]/', '', $key);
                $clean[$cleanKey] = max(0, floatval($val));
            }
            Wo_SaveConfig('trdc_reward_milestones', json_encode($clean));
        }
    }

    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
