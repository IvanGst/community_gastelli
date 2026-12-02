<?php
declare(strict_types=1);

final class Recensione
{
    public function __construct(
        public ?int $id,
        public int $idUtente,
        public int $idStadio,
        public string $evento,
        public string $dataEvento,
        public ?string $foto,
        public int $votoStadio,
        public string $motivazioneStadio,
        public int $votoServizi,
        public string $motivazioneServizi,
        public ?string $username = null,
        public ?string $stadioNome = null,
        public ?string $citta = null,
        public ?string $paese = null
    ) {
    }

    /** @return list<Recensione> */
    public static function tutte(PDO $pdo, ?int $utenteId = null): array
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
        $statement->execute($utenteId === null ? [] : ['utente_id' => $utenteId]);
        $rows = $statement->fetchAll();

        return array_map(static fn (array $row): self => self::daRiga($row), $rows);
    }

    public static function trova(PDO $pdo, int $id): ?self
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

        return $row === false ? null : self::daRiga($row);
    }

    public function salva(PDO $pdo): void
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

    public static function elimina(PDO $pdo, int $id, int $utenteId): bool
    {
        $statement = $pdo->prepare(
            'DELETE FROM recensioni WHERE id = :id AND id_utente = :utente_id'
        );
        $statement->execute(['id' => $id, 'utente_id' => $utenteId]);

        return $statement->rowCount() === 1;
    }

    private static function daRiga(array $row): self
    {
        return new self(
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
