<?php 
if ($f == 'cancel_call') {
    $user_id = Wo_Secure($wo['user']['user_id']);
    // I called and nobody answered or declined: their "incoming call" notification becomes "missed call"
    $missed  = mysqli_query($sqlConnect, "SELECT `to_id`, `type` FROM " . T_AGORA . " WHERE `from_id` = '$user_id' AND `active` = '0' AND `declined` = '0' AND `time` > " . (time() - 180) . " ORDER BY `id` DESC LIMIT 1");
    $missed  = $missed ? mysqli_fetch_assoc($missed) : null;
    $query   = mysqli_query($sqlConnect, "DELETE FROM " . T_VIDEOS_CALLES . " WHERE `from_id` = '$user_id' OR `to_id` = '$user_id'");
    $query   = mysqli_query($sqlConnect, "DELETE FROM " . T_AUDIO_CALLES . " WHERE `from_id` = '$user_id' OR `to_id` = '$user_id'");
    $query   = mysqli_query($sqlConnect, "DELETE FROM " . T_AGORA . " WHERE `from_id` = '$user_id' OR `to_id` = '$user_id'");
    if (!empty($missed)) {
        Wo_SendWebCallPush($missed['to_id'], $missed['type'], 'missed');
    }
    if ($query) {
        $data = array(
            'status' => 200
        );
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
