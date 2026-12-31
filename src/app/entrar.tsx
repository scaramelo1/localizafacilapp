import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { URL_PRIVACIDADE, URL_TERMOS } from '../api/cliente';
import { Cabecalho } from '../componentes/Cabecalho';
import { Botao, Campo } from '../componentes/ui';
import { useConta } from '../conta';
import { cartao, cores, fonte } from '../tema';

// Entrar no app: com a conta Google (o app recebe nome, e-mail e foto) ou, desde o passo 106 (25/12), com e-mail e senha.
// Criar conta manda um link ao e-mail; a conta só entra depois do link. Esqueci a senha manda o link de senha nova.
type Modo = 'entrar' | 'criar' | 'esqueci';

export default function TelaEntrar() {
  const router = useRouter();
  const { usuario, entrarComGoogle, entrarComSenha, criarConta, esqueciSenha } = useConta();
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [modo, setModo] = useState<Modo>('entrar');
  const [nome, setNome] = useState('');
  const [email, setEmail] = useState('');
  const [senha, setSenha] = useState('');
  const [repete, setRepete] = useState('');
  const [aviso, setAviso] = useState<string | null>(null);
  const [mandando, setMandando] = useState(false);

  const trocarModo = (m: Modo) => {
    setModo(m);
    setErro(null);
    setAviso(null);
    setSenha('');
    setRepete('');
  };

  const enviarEmail = async () => {
    setErro(null);
    setAviso(null);
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) return setErro('Confira o e-mail (ex.: maria@gmail.com).');
    if (modo === 'criar') {
      if (nome.trim().length < 2) return setErro('Digite o seu nome.');
      if (senha.length < 6) return setErro('A senha precisa ter pelo menos 6 letras ou números.');
      if (senha !== repete) return setErro('As duas senhas não são iguais.');
    }
    if (modo === 'entrar' && !senha) return setErro('Digite a senha.');
    setMandando(true);
    try {
      if (modo === 'entrar') await entrarComSenha(email, senha);
      else if (modo === 'criar') {
        const msg = await criarConta(nome, email, senha);
        setModo('entrar');
        setSenha('');
        setRepete('');
        setAviso(msg);
      } else {
        setAviso(await esqueciSenha(email));
        setModo('entrar');
      }
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não foi possível. Tente de novo.');
    } finally {
      setMandando(false);
    }
  };

  // entrou (por aqui ou pela volta do Google, que no Android abre a rota /google): sai desta tela uma vez
  const saiu = useRef(false);
  useEffect(() => {
    if (usuario && !saiu.current) {
      saiu.current = true;
      if (router.canGoBack()) router.back();
      else router.replace('/');
    }
  }, [usuario, router]);

  const entrar = async () => {
    setErro(null);
    setEnviando(true);
    try {
      await entrarComGoogle();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não foi possível entrar com o Google.');
    } finally {
      setEnviando(false);
    }
  };

  return (
    <ScrollView contentContainerStyle={{ paddingBottom: 40 }} keyboardShouldPersistTaps="handled">
      <Cabecalho voltar titulo="Que bom ter você aqui!" />
      <View style={{ padding: 20 }}>
        <Text style={estilos.texto}>Entre com a sua conta Google ou com e-mail e senha para guardar seus lugares favoritos e avaliar os comércios.</Text>

        <View style={estilos.lista}>
          {(
            [
              ['heart-outline', 'Guardar seus lugares favoritos'],
              ['star-outline', 'Avaliar e comentar os comércios'],
              ['shield-check-outline', 'A mesma conta do site Localiza Fácil'],
            ] as const
          ).map(([icone, texto]) => (
            <View key={texto} style={estilos.item}>
              <MaterialCommunityIcons name={icone} size={24} color={cores.verde} />
              <Text style={estilos.itemTexto}>{texto}</Text>
            </View>
          ))}
        </View>

        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Entrar com o Google"
          disabled={enviando}
          onPress={entrar}
          style={({ pressed }) => [estilos.google, (pressed || enviando) && { opacity: 0.8 }]}
        >
          {enviando ? <ActivityIndicator color={cores.texto} /> : <MaterialCommunityIcons name="google" size={28} color="#DB4437" />}
          <Text style={estilos.googleTexto}>{enviando ? 'Aguardando o Google...' : 'Entrar com o Google'}</Text>
        </Pressable>

        <View style={estilos.ou}>
          <View style={estilos.ouLinha} />
          <Text style={estilos.ouTexto}>ou com e-mail e senha</Text>
          <View style={estilos.ouLinha} />
        </View>

        <View style={estilos.abas}>
          {(
            [
              ['entrar', 'Entrar'],
              ['criar', 'Criar conta'],
            ] as const
          ).map(([m, texto]) => {
            const ativa = modo === m || (m === 'entrar' && modo === 'esqueci');
            return (
              <Pressable key={m} accessibilityRole="tab" accessibilityState={{ selected: ativa }} onPress={() => trocarModo(m)} style={[estilos.aba, ativa && estilos.abaAtiva]}>
                <Text style={[estilos.abaTexto, ativa && estilos.abaTextoAtiva]}>{texto}</Text>
              </Pressable>
            );
          })}
        </View>

        {aviso && <Text style={estilos.aviso}>{aviso}</Text>}
        {modo === 'esqueci' && <Text style={estilos.dica}>Mandamos um link para o seu e-mail para você criar uma senha nova. Entrou antes pelo Google? Também pode criar uma senha por aqui.</Text>}

        <View style={{ gap: 12, marginTop: 12 }}>
          {modo === 'criar' && <Campo icone="account-outline" placeholder="Seu nome" value={nome} onChangeText={setNome} autoComplete="name" textContentType="name" maxLength={80} />}
          <Campo
            icone="email-outline"
            placeholder="E-mail"
            value={email}
            onChangeText={setEmail}
            autoCapitalize="none"
            autoCorrect={false}
            keyboardType="email-address"
            autoComplete="email"
            textContentType="emailAddress"
            maxLength={160}
          />
          {modo !== 'esqueci' && (
            <Campo
              icone="lock-outline"
              senha
              placeholder={modo === 'criar' ? 'Senha (pelo menos 6)' : 'Senha'}
              value={senha}
              onChangeText={setSenha}
              autoCapitalize="none"
              autoComplete={modo === 'criar' ? 'new-password' : 'current-password'}
              textContentType={modo === 'criar' ? 'newPassword' : 'password'}
              onSubmitEditing={modo === 'entrar' ? enviarEmail : undefined}
            />
          )}
          {modo === 'criar' && <Campo icone="lock-check-outline" senha placeholder="Repita a senha" value={repete} onChangeText={setRepete} autoCapitalize="none" autoComplete="new-password" textContentType="newPassword" />}
        </View>

        {erro && <Text style={estilos.erro}>{erro}</Text>}

        <Botao
          titulo={mandando ? 'Aguarde...' : modo === 'entrar' ? 'Entrar' : modo === 'criar' ? 'Criar conta' : 'Mandar o link'}
          icone={modo === 'entrar' ? 'login' : modo === 'criar' ? 'account-plus-outline' : 'email-send-outline'}
          onPress={enviarEmail}
          desativado={mandando}
          estilo={{ marginTop: 16 }}
        />
        {modo === 'criar' && <Text style={estilos.dica}>Vamos mandar um link para o seu e-mail. A conta funciona depois que você abrir o link.</Text>}
        {modo === 'entrar' && (
          <Text style={[estilos.link, estilos.centro]} onPress={() => trocarModo('esqueci')}>
            Esqueci a senha
          </Text>
        )}
        {modo === 'esqueci' && (
          <Text style={[estilos.link, estilos.centro]} onPress={() => trocarModo('entrar')}>
            Voltar para Entrar
          </Text>
        )}

        <Text style={estilos.nota}>
          Pelo Google, recebemos só o seu nome, e-mail e foto do perfil. Ao entrar ou criar a conta, você concorda com os{' '}
          <Text style={estilos.link} onPress={() => WebBrowser.openBrowserAsync(URL_TERMOS)}>
            Termos de uso
          </Text>{' '}
          e a{' '}
          <Text style={estilos.link} onPress={() => WebBrowser.openBrowserAsync(URL_PRIVACIDADE)}>
            Política de Privacidade
          </Text>
          .
        </Text>
        <Text style={estilos.nota}>Para procurar comércios, não precisa entrar.</Text>
      </View>
    </ScrollView>
  );
}

const estilos = StyleSheet.create({
  texto: { fontSize: fonte.normal, color: cores.texto, lineHeight: 26 },
  lista: { ...cartao, padding: 14, gap: 12, marginTop: 18 },
  item: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  itemTexto: { flex: 1, fontSize: fonte.pequena, color: cores.texto },
  google: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
    minHeight: 60,
    marginTop: 24,
    borderRadius: 10,
    borderWidth: 1.5,
    borderColor: cores.borda,
    backgroundColor: '#fff',
  },
  googleTexto: { fontSize: fonte.media, fontWeight: '700', color: cores.texto },
  erro: { color: cores.erro, fontSize: fonte.normal, marginTop: 14, textAlign: 'center' },
  nota: { fontSize: 15, color: cores.textoSuave, textAlign: 'center', marginTop: 18, lineHeight: 22 },
  link: { color: cores.verde, fontWeight: '700', textDecorationLine: 'underline' },
  centro: { textAlign: 'center', marginTop: 18, fontSize: fonte.normal, padding: 6 },
  ou: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 26 },
  ouLinha: { flex: 1, height: 1.5, backgroundColor: cores.borda },
  ouTexto: { fontSize: fonte.pequena, color: cores.textoSuave, fontWeight: '700' },
  abas: { flexDirection: 'row', marginTop: 14, borderBottomWidth: 1.5, borderBottomColor: cores.borda },
  aba: { flex: 1, alignItems: 'center', paddingVertical: 12, borderBottomWidth: 4, borderBottomColor: 'transparent', marginBottom: -1.5 },
  abaAtiva: { borderBottomColor: cores.verde },
  abaTexto: { fontSize: fonte.normal, fontWeight: '700', color: cores.textoSuave },
  abaTextoAtiva: { color: cores.verde },
  aviso: { marginTop: 14, padding: 14, borderRadius: 10, backgroundColor: cores.verdeClaro, color: cores.verde, fontSize: fonte.pequena, fontWeight: '700', lineHeight: 22 },
  dica: { fontSize: 15, color: cores.textoSuave, marginTop: 12, lineHeight: 22 },
});
