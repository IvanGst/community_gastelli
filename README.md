# Community Recensione Stadi

Community PHP per condividere recensioni di stadi ed eventi. Gli utenti
registrati possono pubblicare recensioni con voti, motivazioni e una foto
facoltativa, e modificare o eliminare solo le proprie recensioni. Per una
recensione si scrivono nome dello stadio, città e paese: se lo stadio non è
ancora presente, viene aggiunto automaticamente al database.

## Avvio

1. Copia `.env.example` in `.env`.
2. Sostituisci le password di esempio in `.env` con password sicure.
3. Avvia i servizi:

   ```sh
   docker compose up --build
   ```

Il sito sara' disponibile su `http://localhost:8081` e phpMyAdmin su
`http://localhost:8083`. Se queste porte sono gia' occupate, modifica
`WEB_PORT` e `PHPMYADMIN_PORT` nel file `.env`.

Le tabelle `utenti`, `stadi` e `recensioni` devono essere gia' presenti nel
database. Tutte le pagine del sito sono gestite da `www/index.php`; la classe
`Recensione` si trova in `www/Recensione.php`. Le password sono salvate con
`password_hash()` e verificate con `password_verify()`. Le foto JPG, PNG e WebP
vengono salvate in `www/uploads`.

Il file `.env` contiene configurazioni locali e non va condiviso o caricato
su GitHub.
