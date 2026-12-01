<?php
if ($f == 'save_user_location' && isset($_POST['lat']) && isset($_POST['lng'])) {
    $lat     = $_POST['lat'];
    $lng     = $_POST['lng'];

    $safe_lat = (is_numeric($lat)) ? $lat : 0;
    $safe_lng = (is_numeric($lng)) ? $lng : 0;

    $update_array = array(
        'lat' => $safe_lat,
        'lng' => $safe_lng,
        'last_location_update' => time(), // when this position was taken
        'loc_permission' => 1
    );
    $data = array('status' => 304);
    if (Wo_UpdateUserData($wo['user']['user_id'], $update_array)) {
        $data['status'] = 200;
        $data['lat']    = floatval($safe_lat);
        $data['lng']    = floatval($safe_lng);
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
