// 31/12 (1.22.0): mesmo visual do site novo (cantos menores, letra menos grossa, topo com o desenho da cidade).
// Visual do Localiza Fácil (modelo do usuário, 07/11): cabeçalho verde-escuro com a paisagem da cidade (morros e igreja),
// título branco com traço amarelo e busca amarela; corpo claro com cartões brancos de borda fina; botões amarelos
// com texto verde. Letras grandes e botões altos (fácil para a terceira idade).
export const cores = {
  fundo: '#F6F8F6', // quase branco
  cartao: '#FFFFFF',
  fundoSuave: '#FFF8E0', // amarelo bem claro: cartão "Tem um comércio?", etiquetas
  texto: '#16201B',
  textoSuave: '#58635D',
  borda: '#DFE4E0',
  verde: '#0D4F30', // verde da logo: títulos, ícones, botões verdes
  verdeEscuro: '#0D4F30', // fundo do cabeçalho por trás da paisagem
  destaque: '#12804C', // verde mais claro: links
  verdeClaro: '#E2EFE7',
  amarelo: '#F9C62B', // amarelo da logo: busca, botões principais, traços
  whatsapp: '#147A34',
  estrela: '#E8A400',
  erro: '#B00020',
};

export const fonte = {
  pequena: 16,
  normal: 18,
  media: 20,
  grande: 22,
  titulo: 30,
};

/** Altura mínima de qualquer coisa tocável (maior que o padrão de 44/48 px). */
export const TOQUE = 56;
export const RAIO = 12;
/** Cantos de botoes e campos; etiquetas usam 6. */
export const RAIO_BOTAO = 10;
/** Espaço livre no fim das telas das abas (a barra de abas fica embaixo, sem cobrir o conteúdo). */
export const ESPACO_BARRA = 28;

/** Sombra bem leve dos cartões (o contorno fino faz o resto). */
export const sombra = {
  shadowColor: '#123222',
  shadowOpacity: 0.06,
  shadowRadius: 8,
  shadowOffset: { width: 0, height: 2 },
  elevation: 1,
} as const;

/** Cartão branco com contorno fino, como no modelo. */
export const cartao = {
  backgroundColor: '#FFFFFF',
  borderRadius: RAIO,
  borderWidth: 1,
  borderColor: '#DFE4E0',
  ...sombra,
} as const;

/** Bom dia / boa tarde / boa noite, pela hora do celular. */
export function saudacao(agora = new Date()) {
  const h = agora.getHours();
  return h < 5 ? 'Boa noite' : h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite';
}
