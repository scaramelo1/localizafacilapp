# Capa automática do evento (1600x1000, 16:10 como a capa do app e do site) para evento sem cartaz (27/12, passo 115).
# Mesmo estilo da imagem de compartilhar (og-imagem.py): paisagem do cabeçalho do app, verde e amarelo, fonte Nunito.
# Chamado por publico/evento-capa.php (gera na 1ª vez e de novo quando o evento muda); também dá para rodar à mão:
#   python3 servidor/evento-capa.py saida.jpg "Título" "DOM" "27" "DEZ" "Domingo, 27 de dezembro · 19h30" "Praça Coronel Joaquim José" "Entrada gratuita" "São João da Boa Vista - SP"
import os, sys
from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
FUNDO = os.path.join(AQUI, '..', 'assets', 'ilustracoes', 'cabecalho.png')
SIMBOLO = os.path.join(AQUI, 'publico', 'assets', 'logo.png')
FONTE = os.path.join(AQUI, 'fontes', 'Nunito.ttf')
W, H = 1600, 1000
BRANCO, AMARELO, VERDE, ESCURO = (255, 255, 255), (247, 198, 0), (0, 92, 56), (16, 38, 27)


def fonte(tam, peso=900):
    f = ImageFont.truetype(FONTE, tam)
    try: f.set_variation_by_axes([peso])
    except Exception: pass
    return f


def cabe(d, texto, tam, peso, largura, minimo=24):
    while tam > minimo:
        f = fonte(tam, peso)
        if d.textlength(texto, font=f) <= largura: return f
        tam -= 2
    return fonte(minimo, peso)


def quebrar(d, texto, f, largura, max_linhas):
    """Quebra em linhas que cabem; None se passar de max_linhas."""
    linhas, atual = [], ''
    for p in texto.split():
        t = (atual + ' ' + p).strip()
        if d.textlength(t, font=f) <= largura: atual = t
        else:
            if atual: linhas.append(atual)
            atual = p
    if atual: linhas.append(atual)
    return linhas if len(linhas) <= max_linhas and all(d.textlength(l, font=f) <= largura for l in linhas) else None


def gerar(saida, titulo, semana, dia, mes, quando, local, selo, cidade):
    # fundo: a paisagem do app cobrindo tudo, bem escurecida para o texto ler
    fundo = Image.open(FUNDO).convert('RGB')
    esc = H / fundo.height
    fundo = fundo.resize((int(fundo.width * esc) + 1, H), Image.LANCZOS)
    x0 = (fundo.width - W) // 2
    img = fundo.crop((x0, 0, x0 + W, H))
    sombra = Image.new('L', (W, H), 0)
    ds = ImageDraw.Draw(sombra)
    for x in range(W):
        ds.line([(x, 0), (x, H)], fill=max(160, int(230 * (1 - x / (W * 1.4)))))
    img.paste(Image.new('RGB', (W, H), (4, 40, 24)), (0, 0), sombra)
    d = ImageDraw.Draw(img)
    m = 90

    # topo: símbolo + Localiza Fácil + cidade
    s = Image.open(SIMBOLO).convert('RGBA').resize((104, 104), Image.LANCZOS)
    img.paste(s, (m - 12, 56), s)
    f = fonte(58, 900)
    d.text((m + 104, 70), 'Localiza ', font=f, fill=BRANCO)
    d.text((m + 104 + d.textlength('Localiza ', font=f), 70), 'Fácil', font=f, fill=AMARELO)
    fc = cabe(d, cidade, 40, 800, W - 2 * m - 620)
    d.text((W - m - d.textlength(cidade, font=fc), 84), cidade, font=fc, fill=BRANCO)

    # folhinha do calendário
    fx, fy, fw, fh = m, 250, 330, 380
    d.rounded_rectangle([fx + 8, fy + 10, fx + fw + 8, fy + fh + 10], 34, fill=(0, 30, 18))
    d.rounded_rectangle([fx, fy, fx + fw, fy + fh], 34, fill=BRANCO)
    d.rounded_rectangle([fx, fy, fx + fw, fy + 96], 34, fill=AMARELO)
    d.rectangle([fx, fy + 60, fx + fw, fy + 96], fill=AMARELO)
    fs = fonte(54, 900)
    d.text((fx + (fw - d.textlength(semana, font=fs)) / 2, fy + 14), semana, font=fs, fill=ESCURO)
    fd = cabe(d, dia, 170, 1000, fw - 40, 60)
    bb = d.textbbox((0, 0), dia, font=fd)
    d.text((fx + (fw - (bb[2] - bb[0])) / 2 - bb[0], fy + 96 + (200 - (bb[3] - bb[1])) / 2 - bb[1]), dia, font=fd, fill=VERDE)
    fm = fonte(58, 900)
    d.text((fx + (fw - d.textlength(mes, font=fm)) / 2, fy + fh - 82), mes, font=fm, fill=VERDE)

    # título (até 3 linhas), quando, onde
    tx = fx + fw + 70
    larg = W - m - tx
    linhas, tam = None, 96
    while tam >= 44:
        ft = fonte(tam, 900)
        linhas = quebrar(d, titulo, ft, larg, 3)
        if linhas: break
        tam -= 4
    if not linhas:
        ft = fonte(44, 900)
        linhas = quebrar(d, titulo, ft, larg, 99)[:3]
        linhas[-1] = linhas[-1].rstrip('.,:;') + '…'
    alt = ft.getbbox('Ág')[3] + 8
    y = fy - 6
    for l in linhas:
        d.text((tx, y), l, font=ft, fill=BRANCO)
        y += alt
    y += 22
    if quando:
        fq = cabe(d, quando, 46, 800, larg)
        d.text((tx, y), quando, font=fq, fill=BRANCO)
        y += fq.getbbox('Ág')[3] + 16
    if local:
        fl = cabe(d, local, 46, 900, larg)
        d.text((tx, y), local, font=fl, fill=AMARELO)
        y += fl.getbbox('Ág')[3] + 26
    if selo:
        fz = fonte(38, 900)
        lz = d.textlength(selo, font=fz)
        d.rounded_rectangle([tx, y, tx + lz + 56, y + 70], 35, fill=AMARELO)
        d.text((tx + 28, y + 12), selo, font=fz, fill=ESCURO)

    # faixa de baixo
    d.rectangle([0, H - 100, W, H], fill=VERDE)
    d.rectangle([0, H - 106, W, H - 100], fill=AMARELO)
    fb = fonte(38, 800)
    d.text((m, H - 76), 'Agenda da cidade no Localiza Fácil', font=fb, fill=BRANCO)
    site = 'localizafacilapp.com.br'
    fsite = fonte(38, 900)
    d.text((W - m - d.textlength(site, font=fsite), H - 76), site, font=fsite, fill=AMARELO)

    tmp = saida + '.tmp.jpg'
    img.save(tmp, 'JPEG', quality=86, optimize=True, progressive=True)
    os.replace(tmp, saida)


if __name__ == '__main__':
    if len(sys.argv) != 10:
        sys.exit('uso: evento-capa.py saida.jpg TITULO SEMANA DIA MES QUANDO LOCAL SELO CIDADE')
    gerar(*sys.argv[1:])
