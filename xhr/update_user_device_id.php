<?php 
if ($f == 'update_user_device_id') {
    if (!empty($_GET['id'])) {
        $id = Wo_Secure($_GET['id']);
        // One browser belongs to whoever is signed in now, so the last person's notifications stop showing here
        $others = $db->where('web_device_id', $id)->where('user_id', $wo['user']['user_id'], '!=')->get(T_USERS, null, array('user_id'));
        foreach ($others as $other) {
            $db->where('user_id', $other->user_id)->update(T_USERS, array('web_device_id' => ''));
            cache($other->user_id, 'users', 'delete');
        }
        if ($id != $wo['user']['web_device_id']) {
            $update = Wo_UpdateUserData($wo['user']['user_id'], array(
                'web_device_id' => $id
            ));
            if ($update) {
                $data = array(
                    'status' => 200
                );
            }
        }
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
