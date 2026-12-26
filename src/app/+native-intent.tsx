// Links que abrem o app por fora:
// - a volta do Google: achafacil:///google?codigo=... (o roteador nao reconhecia o endereco com tres barras);
// - 26/12 (passo 109, Android App Links): links do site https://localizafacilapp.com.br que o Android entrega ao app
//   (app.json > android.intentFilters + /.well-known/assetlinks.json no site). Quem nao tem o app abre o site.
//     /<cidade>/eventos/<nome>-<id>  -> tela do evento
//     /<cidade>/eventos/             -> aba Eventos
//     /<cidade>/c/<nome>-<id>        -> ficha do comercio
export function redirectSystemPath({ path }: { path: string; initial: boolean }) {
  try {
    const site = path.match(/^https?:\/\/(www\.)?localizafacilapp\.com\.br(\/[^?#]*)?/i);
    if (site) {
      const caminho = (site[2] ?? '/').replace(/\/+$/, '');
      const evento = caminho.match(/\/eventos\/[^/]*-(\d+)$/);
      if (evento) return `/evento/${evento[1]}`;
      if (/\/eventos$/.test(caminho)) return '/eventos';
      const ficha = caminho.match(/\/c\/[^/]*-(\d+)$/);
      if (ficha) return `/profissional/${ficha[1]}?origem=link`;
      return '/';
    }
    const semEsquema = path.replace(/^[a-z][a-z0-9+.-]*:\/*/i, '/').replace(/^\/--\//, '/');
    const [caminho, busca = ''] = semEsquema.split('?');
    if (/(^|\/)google\/?$/.test(caminho)) return `/google${busca ? `?${busca}` : ''}`;
    return path;
  } catch {
    return '/';
  }
}
