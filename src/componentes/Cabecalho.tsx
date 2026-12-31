import { MaterialCommunityIcons } from '@expo/vector-icons';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import type { ReactNode } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { useCidade } from '../cidade';
import { cores, fonte } from '../tema';

const DESENHO = require('../../assets/ilustracoes/topo.jpg');
const SIMBOLO = require('../../assets/logo.png');

/** Simbolo e "Localiza Fácil" (Fácil em amarelo), como no site. */
export function Marca({ tamanho = 20 }: { tamanho?: number }) {
  return (
    <View accessibilityRole="header" accessibilityLabel="Localiza Fácil" style={estilos.marcaLinha}>
      <Image source={SIMBOLO} style={{ width: tamanho * 1.7, height: tamanho * 1.7 }} contentFit="contain" accessible={false} />
      <Text style={[estilos.marca, { fontSize: tamanho }]} numberOfLines={1}>
        Localiza <Text style={{ color: cores.amarelo }}>Fácil</Text>
      </Text>
    </View>
  );
}

/** Pílula com a cidade escolhida (contorno branco); tocar abre a troca de cidade. */
export function PilulaCidade() {
  const { cidade, trocarCidade } = useCidade();
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Cidade: ${cidade.nome}. Toque para trocar`}
      onPress={trocarCidade}
      hitSlop={6}
      style={({ pressed }) => [estilos.cidade, pressed && { opacity: 0.8 }]}
    >
      <MaterialCommunityIcons name="map-marker" size={17} color="#fff" />
      <Text style={estilos.cidadeTexto} numberOfLines={1}>
        {cidade.nome}
      </Text>
      <MaterialCommunityIcons name="chevron-down" size={18} color="#fff" />
    </Pressable>
  );
}

type Busca =
  | { texto: string; aoTocar: () => void }
  | { texto: string; valor: string; aoMudar: (t: string) => void; autoFocus?: boolean; aoEnviar?: () => void };

/**
 * Cabeçalho de todas as telas: fundo verde com o desenho da cidade (ou a foto dela, com `fotoCidade`), marca e cidade em cima,
 * título grande e, se tiver, a busca branca com a lupa amarela (botão que abre a busca, ou campo de digitar).
 * `voltar` mostra a seta; `semCidade` esconde a pílula da cidade (tela de escolher a cidade).
 */
export function Cabecalho({
  titulo,
  subtitulo,
  voltar,
  aoVoltar,
  busca,
  semCidade,
  fotoCidade,
  children,
}: {
  titulo?: string;
  subtitulo?: string;
  voltar?: boolean;
  aoVoltar?: () => void;
  busca?: Busca;
  semCidade?: boolean;
  /** Mostra a foto da cidade escolhida quando o servidor tiver uma (tela inicial). */
  fotoCidade?: string;
  children?: ReactNode;
}) {
  const topo = useSafeAreaInsets().top;
  const sair = aoVoltar ?? (() => (router.canGoBack() ? router.back() : router.replace('/')));
  return (
    <View style={[estilos.caixa, { paddingTop: topo + 10, paddingBottom: titulo || busca ? 22 : 14 }]}>
      <Image source={DESENHO} style={StyleSheet.absoluteFill} contentFit="cover" contentPosition="right center" accessible={false} />
      {fotoCidade ? (
        <Image source={fotoCidade} style={StyleSheet.absoluteFill} contentFit="cover" contentPosition="right center" transition={200} accessible={false} />
      ) : null}
      <View style={estilos.linha}>
        {voltar && (
          <Pressable accessibilityRole="button" accessibilityLabel="Voltar" onPress={sair} hitSlop={10} style={estilos.voltar}>
            <MaterialCommunityIcons name="arrow-left" size={28} color="#fff" />
          </Pressable>
        )}
        <Marca />
        <View style={{ flex: 1 }} />
        {!semCidade && <PilulaCidade />}
      </View>

      {titulo ? (
        <View style={{ marginTop: 20, maxWidth: '62%' }}>
          <Text style={estilos.titulo} accessibilityRole="header">
            {titulo}
          </Text>
        </View>
      ) : null}
      {subtitulo ? <Text style={estilos.subtitulo}>{subtitulo}</Text> : null}
      {children}

      {busca && 'aoTocar' in busca ? (
        <Pressable
          accessibilityRole="search"
          accessibilityLabel={busca.texto}
          onPress={busca.aoTocar}
          style={({ pressed }) => [estilos.busca, pressed && { opacity: 0.9 }]}
        >
          <Text style={estilos.buscaTexto} numberOfLines={1}>
            {busca.texto}
          </Text>
          <View style={estilos.lupa}>
            <MaterialCommunityIcons name="magnify" size={26} color={cores.texto} />
          </View>
        </Pressable>
      ) : busca ? (
        <View style={estilos.busca}>
          <MaterialCommunityIcons name="magnify" size={26} color={cores.verde} />
          <TextInput
            value={busca.valor}
            onChangeText={busca.aoMudar}
            placeholder={busca.texto}
            placeholderTextColor={cores.textoSuave}
            autoFocus={busca.autoFocus}
            returnKeyType="search"
            onSubmitEditing={busca.aoEnviar}
            style={estilos.buscaCampo}
            accessibilityLabel={busca.texto}
          />
          {busca.valor.length > 0 && (
            <Pressable accessibilityRole="button" accessibilityLabel="Limpar" hitSlop={10} onPress={() => busca.aoMudar('')}>
              <MaterialCommunityIcons name="close-circle" size={24} color={cores.verde} />
            </Pressable>
          )}
        </View>
      ) : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  caixa: {
    backgroundColor: cores.verdeEscuro,
    paddingHorizontal: 16,
        overflow: 'hidden',
  },
  linha: { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 48 },
  voltar: { width: 40, height: 44, justifyContent: 'center' },
  marcaLinha: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  marca: { color: '#fff', fontWeight: '700', letterSpacing: -0.3 },
  cidade: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 3,
    flexShrink: 1,
    maxWidth: '50%',
    minHeight: 40,
    paddingLeft: 10,
    paddingRight: 6,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.45)',
    backgroundColor: 'rgba(8,48,29,0.72)',
  },
  cidadeTexto: { flexShrink: 1, color: '#fff', fontSize: 14, fontWeight: '700' },
  titulo: {
    color: '#fff',
    fontSize: fonte.titulo,
    fontWeight: '700',
    lineHeight: 35,
    textShadowColor: 'rgba(0,0,0,0.35)',
    textShadowRadius: 6,
    textShadowOffset: { width: 0, height: 1 },
  },
  subtitulo: { maxWidth: '62%', color: '#fff', fontSize: fonte.normal, fontWeight: '600', marginTop: 8 },
  busca: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    minHeight: 56,
    marginTop: 20,
    paddingLeft: 16,
    paddingRight: 6,
    borderRadius: 12,
    backgroundColor: '#fff',
  },
  lupa: { width: 46, height: 44, borderRadius: 9, backgroundColor: cores.amarelo, alignItems: 'center', justifyContent: 'center' },
  buscaTexto: { flex: 1, fontSize: fonte.normal - 1, color: cores.textoSuave },
  buscaCampo: { flex: 1, fontSize: fonte.normal - 1, color: cores.texto, minHeight: 52 },
});
