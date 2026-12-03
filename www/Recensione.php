<?php

class Recensione
{
    public $id;
    public $idUtente;
    public $idStadio;
    public $evento;
    public $dataEvento;
    public $foto;
    public $votoStadio;
    public $motivazioneStadio;
    public $votoServizi;
    public $motivazioneServizi;
    public $username;
    public $stadioNome;
    public $citta;
    public $paese;

    public function __construct(
        $id,
        $idUtente,
        $idStadio,
        $evento,
        $dataEvento,
        $foto,
        $votoStadio,
        $motivazioneStadio,
        $votoServizi,
        $motivazioneServizi,
        $username = null,
        $stadioNome = null,
        $citta = null,
        $paese = null
    ) {
        $this->id = $id;
        $this->idUtente = $idUtente;
        $this->idStadio = $idStadio;
        $this->evento = $evento;
        $this->dataEvento = $dataEvento;
        $this->foto = $foto;
        $this->votoStadio = $votoStadio;
        $this->motivazioneStadio = $motivazioneStadio;
        $this->votoServizi = $votoServizi;
        $this->motivazioneServizi = $motivazioneServizi;
        $this->username = $username;
        $this->stadioNome = $stadioNome;
        $this->citta = $citta;
        $this->paese = $paese;
    }

    public static function tutte($pdo, $utenteId = null)
    {
        $query = 'SELECT r.*, u.username, s.nome AS stadio_nome, s.citta, s.paese
                  FROM recensioni r
                  JOIN utenti u ON u.id = r.id_utente
                  JOIN stadi s ON s.id = r.id_stadio';
        if ($utenteId !== null) {
            $query .= ' WHERE r.id_utente = :utente_id';
        }
        $query .= ' ORDER BY r.data_evento DESC, r.id DESC';

        $statement = $pdo->prepare($query);
        if ($utenteId === null) {
            $statement->execute();
        } else {
            $statement->execute(['utente_id' => $utenteId]);
        }
        $rows = $statement->fetchAll();

        $reviews = [];
        foreach ($rows as $row) {
            $reviews[] = self::daRiga($row);
        }

        return $reviews;
    }

    public static function trova($pdo, $id)
    {
        $statement = $pdo->prepare(
            'SELECT r.*, u.username, s.nome AS stadio_nome, s.citta, s.paese
             FROM recensioni r
             JOIN utenti u ON u.id = r.id_utente
             JOIN stadi s ON s.id = r.id_stadio
             WHERE r.id = :id'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return self::daRiga($row);
    }

    public function salva($pdo)
    {
        $values = [
            'id_utente' => $this->idUtente,
            'id_stadio' => $this->idStadio,
            'evento' => $this->evento,
            'data_evento' => $this->dataEvento,
            'foto' => $this->foto,
            'voto_stadio' => $this->votoStadio,
            'motivazione_stadio' => $this->motivazioneStadio,
            'voto_servizi' => $this->votoServizi,
            'motivazione_servizi' => $this->motivazioneServizi,
        ];

        if ($this->id === null) {
            $statement = $pdo->prepare(
                'INSERT INTO recensioni
                    (id_utente, id_stadio, evento, data_evento, foto, voto_stadio,
                     motivazione_stadio, voto_servizi, motivazione_servizi)
                 VALUES
                    (:id_utente, :id_stadio, :evento, :data_evento, :foto, :voto_stadio,
                     :motivazione_stadio, :voto_servizi, :motivazione_servizi)'
            );
            $statement->execute($values);
            $this->id = (int) $pdo->lastInsertId();

            return;
        }

        $values['id'] = $this->id;
        $statement = $pdo->prepare(
            'UPDATE recensioni
             SET id_stadio = :id_stadio, evento = :evento, data_evento = :data_evento,
                 foto = :foto, voto_stadio = :voto_stadio,
                 motivazione_stadio = :motivazione_stadio, voto_servizi = :voto_servizi,
                 motivazione_servizi = :motivazione_servizi
             WHERE id = :id AND id_utente = :id_utente'
        );
        $statement->execute($values);
    }

    public static function elimina($pdo, $id, $utenteId)
    {
        $statement = $pdo->prepare(
            'DELETE FROM recensioni WHERE id = :id AND id_utente = :utente_id'
        );
        $statement->execute(['id' => $id, 'utente_id' => $utenteId]);

        return $statement->rowCount() === 1;
    }

    private static function daRiga($row)
    {
        return new Recensione(
            (int) $row['id'],
            (int) $row['id_utente'],
            (int) $row['id_stadio'],
            (string) $row['evento'],
            (string) $row['data_evento'],
            $row['foto'] === null ? null : (string) $row['foto'],
            (int) $row['voto_stadio'],
            (string) $row['motivazione_stadio'],
            (int) $row['voto_servizi'],
            (string) $row['motivazione_servizi'],
            (string) $row['username'],
            (string) $row['stadio_nome'],
            (string) $row['citta'],
            (string) $row['paese']
        );
    }
}
