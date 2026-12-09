# One WP Feed RSS Monitor

Plugin do Player Select que monitora um ou mais feeds RSS de podcast e publica
os episódios como posts do WordPress, com categoria, tags, capa e metas de
episódio.

## Requisitos

- WordPress 6.0+
- PHP 8.0+

## Instalação

1. Copie a pasta `one-wp-feed-rss-monitor` para `wp-content/plugins/`.
2. Ative em **Plugins**.
3. Acesse **Feed RSS Monitor** no menu do admin.

A pasta não deve ter sufixo de versão (`-1.1.0` etc.). A versão fica no header
do plugin e em `ONE_WP_FEED_RSS_MONITOR_VERSION`.

## Configuração

- **URLs dos feeds RSS**: uma URL HTTP/HTTPS por linha. Todas são validadas no
  salvamento.
- **Categoria padrão**: aplicada a todos os episódios importados.
- **Termos por categoria**: se o termo aparecer no título do episódio, a
  categoria correspondente também é atribuída.

O salvamento usa AJAX autenticado (`manage_options` + nonce). Não há endpoints
anônimos de escrita.

## Importação

- **Manual**: botão “Atualizar posts/episódios” na tela do plugin.
- **Automática**: evento WP-Cron horário (`one_wp_feed_rss_monitor_cron`).
  Em produção, mantenha um cron real apontando para `wp-cron.php`
  (ou um system cron chamando `wp cron event run`). O plugin usa um transient
  de lock de 15 minutos para impedir execuções sobrepostas.

Em ambientes com `DISABLE_WP_CRON=true`, o evento não roda sozinho; use o botão
manual ou chame o hook `one_wp_feed_rss_monitor_cron` por um script/CLI.

## Deduplicação

Cada episódio importado recebe o meta `episode_guid` (GUID/link do feed). A
busca por existentes usa esse meta. Na primeira execução após a atualização,
há fallback por título para reconhecer os posts antigos e gravar o GUID neles.

## Metas gravadas nos posts

| Meta | Descrição |
|---|---|
| `episode_link` | Link original do episódio no feed |
| `episode_mp3_url` | URL do áudio (enclosure) |
| `episode_duration` | Duração (itunes:duration) |
| `episode_season` | Temporada (itunes:season) |
| `episode_number` | Número do episódio (itunes:episode) |
| `episode_type` | full/trailer/bonus (itunes:episodeType) |
| `episode_explicit` | Explicit do episódio |
| `episode_cover` | URL da capa (itunes:image) |
| `episode_guid` | GUID/link usado na deduplicação |
| `episode_file_size` | Tamanho do enclosure em bytes (quando o feed informa) |

## Segurança

- Handlers AJAX de escrita exigem nonce e `manage_options`.
- Os feeds são buscados pela HTTP API do WordPress, com timeout e validação de
  resposta; feeds inválidos geram erro amigável em vez de fatal.
- Templates têm guarda `ABSPATH`.

## Changelog

### 1.3.0 — 2026-12

- Removidos os hooks `wp_ajax_nopriv` de save e importação.
- Nonce + capability nos dois handlers; respostas JSON padronizadas.
- Validação item a item das URLs e do mapa `ids_to_terms`.
- Busca de feed via `wp_remote_get` com timeout e validação de XML.
- Deduplicação por `episode_guid` (com fallback por título na transição).
- `remove_accents()` no lugar de `iconv`.
- Categorias atribuídas fora do loop e categoria padrão sempre aplicada.
- `post_date` local + `post_date_gmt` consistentes.
- Cache-bust pela versão do plugin.
- Agendamento horário real via WP-Cron com lock.
- Templates com escaping e guarda `ABSPATH`.
- README reescrito.

### 1.2.0

- Multi-feed e botão manual de importação.

### 1.1.0

- Primeira versão pública.
