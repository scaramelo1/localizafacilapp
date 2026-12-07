// 07/12/2026 (pedido do usuario): mensagem para o comercio ativado no FSA Sites, no estilo chat.
// Balao no canto da tela + janela de baixo para cima so deste comercio. O envio vai para api/recado-fsa.php (igual ao site),
// que repassa ao painel do dono no FSA Sites (aviso no celular dele).
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useRef, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';

import { chamar, ErroApi } from '../api/cliente';
import { cores, fonte } from '../tema';
import { Botao } from './ui';

export function BalaoMensagem({ aoAbrir }: { aoAbrir: () => void }) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel="Mandar mensagem para o comércio"
      onPress={aoAbrir}
      style={({ pressed }) => [estilos.balao, pressed && { opacity: 0.88 }]}
    >
      <MaterialCommunityIcons name="message-text" size={28} color="#fff" />
    </Pressable>
  );
}

export function ChatComercio({ id, nome, aberto, aoFechar }: { id: number; nome: string; aberto: boolean; aoFechar: () => void }) {
  const [mensagem, setMensagem] = useState('');
  const [quem, setQuem] = useState('');
  const [telefone, setTelefone] = useState('');
  const [aceite, setAceite] = useState(false);
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [enviada, setEnviada] = useState<{ texto: string; telefone: string } | null>(null);
  const inicio = useRef(0);
  if (aberto && !inicio.current) inicio.current = Date.now();

  const enviar = async () => {
    setErro(null);
    if (mensagem.trim().length < 2) return setErro('Escreva a sua mensagem.');
    if (quem.trim().length < 2) return setErro('Escreva o seu nome.');
    if (telefone.replace(/\D/g, '').length < 10) return setErro('Escreva o telefone com DDD.');
    if (!aceite) return setErro('Marque que concorda em enviar os seus dados.');
    setEnviando(true);
    try {
      await chamar('recado-fsa.php', 'POST', {
        id,
        t: Date.now() - (inicio.current || Date.now()),
        mensagem: mensagem.trim(),
        nome: quem.trim(),
        telefone: telefone.trim(),
        consentimento: 1,
      });
      setEnviada({ texto: mensagem.trim(), telefone: telefone.trim() });
      setMensagem('');
    } catch (e) {
      setErro(e instanceof ErroApi ? e.message : 'Não deu para enviar. Tente de novo ou use o WhatsApp.');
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
              <Text style={estilos.subtitulo}>Responde pelo seu telefone</Text>
            </View>
            <Pressable accessibilityRole="button" accessibilityLabel="Fechar" onPress={aoFechar} hitSlop={12}>
              <MaterialCommunityIcons name="close" size={28} color="#fff" />
            </Pressable>
          </View>
          <ScrollView contentContainerStyle={estilos.corpo} keyboardShouldPersistTaps="handled">
            <Text style={estilos.bolha}>Olá! Escreva a sua mensagem. O dono recebe no celular e chama você pelo telefone que deixar aqui.</Text>
            {enviada ? (
              <>
                <Text style={[estilos.bolha, estilos.minha]}>{enviada.texto}</Text>
                <View style={[estilos.bolha, { flexDirection: 'row', gap: 8, alignItems: 'center' }]}>
                  <MaterialCommunityIcons name="check-circle" size={22} color={cores.whatsapp} />
                  <Text style={[estilos.bolhaTexto, { flex: 1 }]}>Mensagem enviada! O dono vai chamar você no {enviada.telefone}.</Text>
                </View>
                <Botao titulo="Fechar" tipo="contorno" onPress={aoFechar} />
              </>
            ) : (
              <View style={{ gap: 10 }}>
                <TextInput
                  value={mensagem}
                  onChangeText={setMensagem}
                  placeholder="Do que você precisa?"
                  placeholderTextColor={cores.textoSuave}
                  multiline
                  maxLength={2000}
                  style={[estilos.campo, { minHeight: 90, textAlignVertical: 'top' }]}
                  accessibilityLabel="Mensagem"
                />
                <TextInput
                  value={quem}
                  onChangeText={setQuem}
                  placeholder="Seu nome"
                  placeholderTextColor={cores.textoSuave}
                  maxLength={120}
                  autoComplete="name"
                  style={estilos.campo}
                  accessibilityLabel="Seu nome"
                />
                <TextInput
                  value={telefone}
                  onChangeText={setTelefone}
                  placeholder="Seu telefone / WhatsApp"
                  placeholderTextColor={cores.textoSuave}
                  keyboardType="phone-pad"
                  maxLength={20}
                  autoComplete="tel"
                  style={estilos.campo}
                  accessibilityLabel="Seu telefone ou WhatsApp"
                />
                <Pressable
                  accessibilityRole="checkbox"
                  accessibilityState={{ checked: aceite }}
                  onPress={() => setAceite(!aceite)}
                  style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}
                >
                  <MaterialCommunityIcons name={aceite ? 'checkbox-marked' : 'checkbox-blank-outline'} size={26} color={cores.verde} />
                  <Text style={[estilos.bolhaTexto, { flex: 1, fontSize: fonte.pequena - 2 }]}>
                    Concordo em enviar meus dados para {nome} entrar em contato comigo.
                  </Text>
                </Pressable>
                {erro ? <Text style={estilos.erro}>{erro}</Text> : null}
                <Botao titulo={enviando ? 'Enviando...' : 'Enviar'} icone="send" tipo="amarelo" desativado={enviando} onPress={enviar} />
              </View>
            )}
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const estilos = StyleSheet.create({
  balao: {
    position: 'absolute',
    right: 18,
    bottom: 22,
    width: 62,
    height: 62,
    borderRadius: 31,
    backgroundColor: cores.verde,
    alignItems: 'center',
    justifyContent: 'center',
    elevation: 6,
    shadowColor: '#000',
    shadowOpacity: 0.25,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
  },
  fundo: { flex: 1, backgroundColor: 'rgba(0,0,0,0.35)' },
  janela: { backgroundColor: cores.fundo, borderTopLeftRadius: 22, borderTopRightRadius: 22, maxHeight: '88%', overflow: 'hidden' },
  topo: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: cores.verde, paddingHorizontal: 18, paddingVertical: 16 },
  titulo: { color: '#fff', fontSize: fonte.media, fontWeight: '800' },
  subtitulo: { color: '#fff', opacity: 0.85, fontSize: fonte.pequena - 2 },
  corpo: { padding: 16, gap: 10, paddingBottom: 32 },
  bolha: {
    backgroundColor: cores.cartao,
    borderWidth: 1,
    borderColor: cores.borda,
    borderRadius: 16,
    borderTopLeftRadius: 4,
    padding: 12,
    maxWidth: '90%',
    fontSize: fonte.pequena,
    color: cores.texto,
  },
  bolhaTexto: { fontSize: fonte.pequena, color: cores.texto },
  minha: { alignSelf: 'flex-end', backgroundColor: cores.verdeClaro, borderColor: cores.verdeClaro, borderTopLeftRadius: 16, borderTopRightRadius: 4 },
  campo: {
    backgroundColor: cores.cartao,
    borderWidth: 2,
    borderColor: cores.borda,
    borderRadius: 14,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: fonte.pequena,
    color: cores.texto,
  },
  erro: { color: cores.erro, fontWeight: '700', fontSize: fonte.pequena - 1 },
});
