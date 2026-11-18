<?php
class Sessions extends Model {
    
    protected $table = "session";


    public function insert(array $datas)
    {
        $keys = array_keys($datas);
        $query = "INSERT INTO $this->table (". implode(", ", $keys) .") VALUES(:". implode(", :", $keys) .")";
        $q = $this->db->prepare($query);
        return $q->execute($datas);
    }

    public function createWithAssociations(array $session, array $seriesIds, array $teachingIds): bool
    {
        $this->db->beginTransaction();

        try {
            $this->insert($session);

            $seriesStatement = $this->db->prepare(
                'INSERT INTO session_series (session_id, serie_id) VALUES (:session_id, :serie_id)'
            );
            foreach ($seriesIds as $serieId) {
                $seriesStatement->execute([
                    'session_id' => $session['session_id'],
                    'serie_id' => $serieId,
                ]);
            }

            $teachingStatement = $this->db->prepare(
                'INSERT INTO session_teachings (session_id, enseignement_id)
                 VALUES (:session_id, :enseignement_id)'
            );
            foreach ($teachingIds as $teachingId) {
                $teachingStatement->execute([
                    'session_id' => $session['session_id'],
                    'enseignement_id' => $teachingId,
                ]);
            }

            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    public function all()
    {
        $query = "SELECT * FROM $this->table ORDER BY date_debut DESC, created_at DESC";
        $q = $this->db->prepare($query);
        $q->execute(); 
        return $q->fetchAll();
    }

    public function latest()
    {
        $query = "SELECT * FROM $this->table ORDER BY date_debut DESC, created_at DESC LIMIT 1";
        $q = $this->db->prepare($query);
        $q->execute();
        return $q->fetch(PDO::FETCH_OBJ);
    }

    public function update(array $datas, string $where = 'session_id')
    {
        $query = "UPDATE $this->table SET ";

        foreach ($datas as $key => $data) 
        {
            if($key !== $where)
            {
                $query .= "$key = :$key, ";
            }
        }
        $query = substr($query, 0, -2);
        $query .= " WHERE $where = :$where";

        $q = $this->db->prepare($query);
        return $q->execute($datas);
    }

    public function find($sessionId)
    {
        $query = "SELECT * FROM $this->table WHERE session_id = :session_id LIMIT 1";
        $q = $this->db->prepare($query);
        $q->execute(['session_id' => $sessionId]);
        return $q->fetch(PDO::FETCH_OBJ);
    }
}