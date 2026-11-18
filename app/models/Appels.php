<?php
class Appels extends Model {
    
    protected $table = "appels";

    public function insert(array $datas)
    {
        $query = "INSERT INTO {$this->table} (appel_id, is_live)
                  VALUES (:appel_id, :is_live)
                  ON DUPLICATE KEY UPDATE is_live = VALUES(is_live)";
        $statement = $this->db->prepare($query);
        return $statement->execute([
            'appel_id' => $datas['appel_id'],
            'is_live' => $datas['is_live'],
        ]);
    }

    public function getLiveStatus()
    {
        $stmt = $this->db->prepare("SELECT is_live FROM $this->table WHERE appel_id = 1");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ);
    }
}