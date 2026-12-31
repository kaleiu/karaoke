# Karaoke de casa

App PHP sense base de dades (`index.php`, i `partida.php` amb la partida de 5 rondes, les cançons proposades i els reptes), desplegada amb Plesk des d'aquest repositori.

- Tota la interfície i els textos, en català.
- Mai no s'edita res directament al servidor: tots els canvis passen per aquest repositori.
- `karaoke-dades.php` el crea l'app al servidor (contrasenya, clau de YouTube, jugadors i cua) i no va mai al repo.
- Pantalles: `?tv` (tele, cal contrasenya d'amfitrió), `?s=CODI` (mòbils, via QR) i la pàgina inicial d'amfitrió.
- Abans de pujar canvis: `php -l` als dos fitxers i provar-ho amb `php -S`.
- Puntuació de la veu: l'analitza el mòbil de qui canta (`to()` i `puntua()`), només n'envia la nota. Cal `https`. No compara amb la melodia original.
- Dos modes: partida de 5 rondes (`$d['joc']`) i karaoke lliure (`joc` = null). Provar sempre tots dos.
