import * as Notifications from 'expo-notifications';
import { Stack, useRouter } from 'expo-router';
import { useEffect } from 'react';
import { StatusBar } from 'expo-status-bar';
import { Linking } from 'react-native';

import { Abertura } from '../componentes/Abertura';
import { ProvedorCidade } from '../cidade';
import { ProvedorConta } from '../conta';
import { cores } from '../tema';
import { abrirLoja, useAvisoDeVersao } from '../versao';

/**
 * Tocar num aviso (também com o app fechado): o de administração abre a tela Administração; a notificação dos admins
 * abre a ficha do comércio, quando tem um, ou só o app.
 */
function AbrirAvisos() {
  const router = useRouter();
  useEffect(() => {
    let ultimo = '';
    const abrir = (r: Notifications.NotificationResponse | null) => {
      if (!r || r.notification.request.identifier === ultimo) return;
      ultimo = r.notification.request.identifier;
      const dados = r.notification.request.content.data ?? {};
      // 26/12 (passo 108): aviso de evento abre a tela do evento (ou a agenda, quando junta varios). O url que vem
      // junto e para o app antigo (ate a 1.19), que abre a pagina do evento no navegador.
      if (dados.tela === 'evento' && Number(dados.id) > 0) {
        router.push(`/evento/${Number(dados.id)}`);
        return;
      }
      if (dados.tela === 'eventos') {
        router.push('/eventos');
        return;
      }
      // 26/12 (passo 110): notificacao de versao nova
      if (dados.tela === 'atualizar') {
        abrirLoja();
        return;
      }
      // 19/11: relatorio mensal do dono (e outros avisos com pagina do site): abre o link no navegador
      if (typeof dados.url === 'string' && dados.url.startsWith('https://localizafacilapp.com.br/')) {
        Linking.openURL(dados.url).catch(() => {});
        return;
      }
      if (dados.tela === 'admin') router.push('/admin');
      else if (dados.tela === 'profissional' && Number(dados.id) > 0) router.push(`/profissional/${Number(dados.id)}?origem=link`);
      // 19/11 (passo 107): aviso local "Como foi no X?" (src/pedirAvaliacao.ts): abre a ficha com o convite para avaliar
      else if (dados.tela === 'avaliar' && Number(dados.id) > 0) router.push(`/profissional/${Number(dados.id)}?origem=link&avaliar=1`);
    };
    try {
      abrir(Notifications.getLastNotificationResponse());
    } catch {
      // sem módulo de avisos (Expo Go): nada a abrir
    }
    const assinatura = Notifications.addNotificationResponseReceivedListener(abrir);
    return () => assinatura.remove();
  }, [router]);
  return null;
}

export default function Raiz() {
  useAvisoDeVersao();
  return (
    <Abertura>
      <ProvedorCidade>
        <ProvedorConta>
          {/* todas as telas têm o cabeçalho verde: ícones claros na barra de status */}
          <StatusBar style="light" />
          <AbrirAvisos />
          <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: cores.fundo } }}>
            <Stack.Screen name="(abas)" />
            <Stack.Screen name="categoria/[id]" />
            <Stack.Screen name="busca" />
            <Stack.Screen name="profissional/[id]" />
            <Stack.Screen name="evento/[id]" />
            <Stack.Screen name="avaliar/[id]" />
            <Stack.Screen name="entrar" />
            <Stack.Screen name="google" options={{ animation: 'none' }} />
            <Stack.Screen name="meu-negocio" />
            <Stack.Screen name="planos" />
            <Stack.Screen name="sobre" />
            <Stack.Screen name="admin" />
            <Stack.Screen name="notificar" />
          </Stack>
        </ProvedorConta>
      </ProvedorCidade>
    </Abertura>
  );
}
