<?php
class Vues extends Model {
    
    protected $table = "enseignement_vues";

    public function __construct()
    {
        parent::__construct();
    }

    public function enregistrerVueUnique($idEnseignement, $session_id, $idSerie, $idUser) 
    {
        $stmt = $this->db->prepare("
            INSERT INTO {$this->table}
                (enseignement_id, user_id, session_id, serie_id, viewed_at, user_agent, ip_address)
            SELECT :enseignement_id, :user_id, :session_id, :serie_id, :viewed_at, :user_agent, :ip_address
            WHERE NOT EXISTS (
                SELECT 1 FROM {$this->table}
                WHERE enseignement_id = :existing_enseignement_id
                  AND user_id = :existing_user_id
                  AND session_id = :existing_session_id
                LIMIT 1
            )
        ");
        $stmt->execute([
            'enseignement_id' => $idEnseignement,
            'user_id' => $idUser,
            'session_id' => $session_id,
            'serie_id' => $idSerie,
            'viewed_at' => date('Y-m-d H:i:s'),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'existing_enseignement_id' => $idEnseignement,
            'existing_user_id' => $idUser,
            'existing_session_id' => $session_id,
        ]);
        return $stmt->rowCount() === 1;
    }

    public function countAll($conditions = [], $cacheKey = null)
    {
        $query = "SELECT COUNT(*) as total FROM {$this->table}";
        $params = [];
        
        if (!empty($conditions)) {
            $query .= " WHERE ";
            $clauses = [];
            
            foreach ($conditions as $key => $value) {
                if (is_array($value)) {
                    // Gestion de la clause IN (ex: status => [0, 1])
                    $placeholders = [];
                    foreach ($value as $index => $val) {
                        $paramName = "{$key}_{$index}";
                        $placeholders[] = ":$paramName";
                        $params[$paramName] = $val;
                    }
                    $clauses[] = "$key IN (" . implode(", ", $placeholders) . ")";
                } else {
                    // Gestion de l'égalité classique
                    $clauses[] = "$key = :$key";
                    $params[$key] = $value;
                }
            }
            $query .= implode(" AND ", $clauses);
        }

        $q = $this->db->prepare($query);
        $q->execute($params);
        $result = $q->fetch(PDO::FETCH_OBJ); // Utilisation de FETCH_OBJ pour correspondre à votre accès ->total

        return $result ? (int)$result->total : 0;
    }

}