// 07/12/2026 (pedido do usuario): comercio Destaque com o atendente virtual ligado no FSA Sites conversa com a IA no app,
// igual ao chat do site dele (mesmo endereco: https://fsadesigners.com.br/s/chat.php). A conversa fica guardada no
// celular (codigo do visitante por site) e, com a janela aberta, busca as respostas do dono a cada 6 segundos.
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useCallback, useEffect, useRef, useState, type ComponentRef } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';

import { Armazenamento } from '../armazenamento';
import { cores, fonte } from '../tema';

const CHAT_API = 'https://fsadesigners.com.br/s/chat.php';

type Msg = { id: number; de: 'eu' | 'ia' | 'equipe'; texto: string };

function codigoVisitante(site: string): string {
  const chave = `chat_ia_${site}`;
  let c = Armazenamento.ler(chave);
  if (!c || !/^[a-f0-9]{32}$/.test(c)) {
    c = '';
    for (let i = 0; i < 32; i++) c += Math.floor(Math.random() * 16).toString(16);
    Armazenamento.gravar(chave, c);
  }
  return c;
}

export function ChatIA({ site, nome, aberto, aoFechar }: { site: string; nome: string; aberto: boolean; aoFechar: () => void }) {
  const [msgs, setMsgs] = useState<Msg[]>([]);
  const [texto, setTexto] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const rolagem = useRef<ComponentRef<typeof ScrollView>>(null);
  const visitante = useRef('');
  if (!visitante.current) visitante.current = codigoVisitante(site);
  const ultimo = msgs.length ? msgs[msgs.length - 1].id : 0;

  const juntar = useCallback((novas: Msg[]) => {
    if (!novas?.length) return;
    setMsgs((atual) => {
      const ids = new Set(atual.map((m) => m.id));
      return [...atual, ...novas.filter((m) => !ids.has(m.id))];
    });
  }, []);

  // ao abrir e a cada 6 s com a janela aberta: mensagens novas (inclusive a resposta do dono)
  useEffect(() => {
    if (!aberto) return;
    let parar = false;
    const buscar = () =>
      fetch(`${CHAT_API}?site=${encodeURIComponent(site)}&visitante=${visitante.current}&depois=${ultimo}`)
        .then((r) => r.json())
        .then((r) => { if (!parar && r.mensagens) juntar(r.mensagens); })
        .catch(() => {});
    buscar();
    const t = setInterval(buscar, 6000);
    return () => { parar = true; clearInterval(t); };
  }, [aberto, site, ultimo, juntar]);

  useEffect(() => {
    const t = setTimeout(() => rolagem.current?.scrollToEnd({ animated: true }), 80);
    return () => clearTimeout(t);
  }, [msgs.length, enviando]);

  const enviar = async () => {
    const t = texto.trim();
    if (!t || enviando) return;
    setErro(null);
    setEnviando(true);
    setTexto('');
    try {
      const r = await fetch(CHAT_API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ site, visitante: visitante.current, texto: t }),
      }).then((x) => x.json());
      if (r.erro) {
        setErro(r.erro);
        setTexto(t);
      } else juntar(r.mensagens ?? []);
    } catch {
      setErro('Sem internet. Confira a conexão e tente de novo.');
      setTexto(t);
    } finally {
      setEnviando(false);
    }
  };

  return (
    <Modal visible={aberto} transparent animationType="slide" onRequestClose={aoFechar}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={estilos.fundo}>
        <Pressable style={{ flex: 1 }} onPress={aoFechar} accessibilityLabel="Fechar" />
        <View style={estilos.janela}>
          <View style={estilos.topo}>
            <View style={{ flex: 1 }}>
              <Text style={estilos.titulo} numberOfLines={1}>{nome}</Text>
              <Text style={estilos.subtitulo}>Atendimento 24h</Text>
            </View>
            <Pressable accessibilityRole="button" accessibilityLabel="Fechar" onPress={aoFechar} hitSlop={12}>
              <MaterialCommunityIcons name="close" size={28} color="#fff" />
            </Pressable>
          </View>
          <ScrollView ref={rolagem} style={{ flexGrow: 0 }} contentContainerStyle={estilos.corpo} keyboardShouldPersistTaps="handled">
            <Text style={estilos.bolha}>Olá! Como posso ajudar? Pode perguntar sobre serviços, horários, preços e como agendar.</Text>
            {msgs.map((m) => (
              <Text key={m.id} style={[estilos.bolha, m.de === 'eu' && estilos.minha]}>
                {m.de === 'equipe' ? <Text style={{ fontWeight: '700' }}>Equipe: </Text> : null}
                {m.texto}
              </Text>
            ))}
            {enviando ? (
              <View style={[estilos.bolha, { flexDirection: 'row', gap: 8, alignItems: 'center' }]}>
                <ActivityIndicator size="small" color={cores.verde} />
                <Text style={{ color: cores.textoSuave, fontSize: fonte.pequena - 2 }}>digitando...</Text>
              </View>
            ) : null}
            {erro ? <Text style={estilos.erro}>{erro}</Text> : null}
          </ScrollView>
          <Text style={estilos.aviso}>Atendimento automático. Se você informar nome e telefone, eles serão usados só para o comércio retornar o seu contato.</Text>
          <View style={estilos.linha}>
            <TextInput
              value={texto}
              onChangeText={setTexto}
              placeholder="Escreva sua mensagem"
              placeholderTextColor={cores.textoSuave}
              maxLength={1000}
              multiline
              style={estilos.campo}
              accessibilityLabel="Mensagem"
            />
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Enviar"
              onPress={enviar}
              disabled={enviando || !texto.trim()}
              style={({ pressed }) => [estilos.enviar, (enviando || !texto.trim()) && { opacity: 0.5 }, pressed && { opacity: 0.85 }]}
            >
              <MaterialCommunityIcons name="send" size={24} color="#fff" />
            </Pressable>
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const estilos = StyleSheet.create({
  fundo: { flex: 1, backgroundColor: 'rgba(0,0,0,0.35)' },
  janela: { backgroundColor: cores.fundo, borderTopLeftRadius: 22, borderTopRightRadius: 22, maxHeight: '88%', overflow: 'hidden' },
  topo: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: cores.verde, paddingHorizontal: 18, paddingVertical: 16 },
  titulo: { color: '#fff', fontSize: fonte.media, fontWeight: '700' },
  subtitulo: { color: '#fff', opacity: 0.85, fontSize: fonte.pequena - 2 },
  corpo: { padding: 16, gap: 10 },
  bolha: {
    alignSelf: 'flex-start',
    backgroundColor: cores.cartao,
    borderWidth: 1,
    borderColor: cores.borda,
    borderRadius: 10,
    borderTopLeftRadius: 4,
    padding: 12,
    maxWidth: '88%',
    fontSize: fonte.pequena,
    color: cores.texto,
  },
  minha: { alignSelf: 'flex-end', backgroundColor: cores.verde, borderColor: cores.verde, color: '#fff', borderTopLeftRadius: 16, borderTopRightRadius: 4 },
  aviso: { fontSize: fonte.pequena - 4, color: cores.textoSuave, textAlign: 'center', paddingHorizontal: 16, paddingVertical: 6, backgroundColor: cores.cartao, borderTopWidth: 1, borderTopColor: cores.borda },
  linha: { flexDirection: 'row', gap: 8, padding: 10, paddingBottom: 18, backgroundColor: cores.cartao, alignItems: 'flex-end' },
  campo: {
    flex: 1,
    maxHeight: 120,
    backgroundColor: cores.fundo,
    borderWidth: 1,
    borderColor: cores.borda,
    borderRadius: 10,
    paddingHorizontal: 16,
    paddingVertical: 10,
    fontSize: fonte.pequena,
    color: cores.texto,
  },
  enviar: { width: 48, height: 48, borderRadius: 24, backgroundColor: cores.verde, alignItems: 'center', justifyContent: 'center' },
  erro: { color: cores.erro, fontWeight: '700', fontSize: fonte.pequena - 1 },
});
