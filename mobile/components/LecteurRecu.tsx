import { forwardRef, useCallback, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { View } from 'react-native';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import { WebView, type WebViewMessageEvent } from 'react-native-webview';

import { API_URL } from '@/lib/api';

export type LecteurRecuRef = {
  /** Lit la photo du reçu (uri locale) et renvoie le texte lu. Ne lève jamais d'erreur : un échec donne ''. */
  lire: (uri: string) => Promise<string>;
};

const DELAI_MAX_MS = 60000;
// Le site qui sert le moteur de lecture (dossier /ocr), le même que l'API.
const SITE = API_URL.replace(/\/api\/v1\/?$/, '');

/**
 * Page web cachée qui lit les reçus avec le même moteur que le site (tesseract.js, servi par le site dans /ocr).
 * La photo reste sur le téléphone : seule la page de lecture vient du site. Créée à la première lecture.
 */
function pageLecture(site: string): string {
  return `<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>
<script src="${site}/ocr/tesseract.min.js"></script>
<script>
  var travailleur = null;
  function envoyer(o) { window.ReactNativeWebView.postMessage(JSON.stringify(o)); }
  function obtenir() {
    if (!travailleur) {
      travailleur = Tesseract.createWorker('fra', 1, {
        workerPath: '${site}/ocr/worker.min.js', corePath: '${site}/ocr', langPath: '${site}/ocr', gzip: false
      });
    }
    return travailleur;
  }
  window.lireRecu = function (id, image) {
    obtenir()
      .then(function (w) { return w.recognize(image); })
      .then(function (r) { envoyer({ id: id, texte: (r && r.data && r.data.text) || '' }); })
      .catch(function () { travailleur = null; envoyer({ id: id, texte: '' }); });
  };
  envoyer({ pret: !!window.Tesseract });
</script></body></html>`;
}

const LecteurRecu = forwardRef<LecteurRecuRef>(function LecteurRecu(_props, ref) {
  const [actif, setActif] = useState(false);
  const vue = useRef<WebView>(null);
  const pret = useRef(false);
  const enAttente = useRef<((ok: boolean) => void)[]>([]);
  const demandes = useRef(new Map<number, (texte: string) => void>());
  const compteur = useRef(0);
  const html = useMemo(() => pageLecture(SITE), []);

  const surMessage = useCallback((e: WebViewMessageEvent) => {
    let d: { pret?: boolean; id?: number; texte?: string };
    try {
      d = JSON.parse(e.nativeEvent.data);
    } catch {
      return;
    }
    if (d.pret !== undefined) {
      pret.current = d.pret;
      enAttente.current.splice(0).forEach((f) => f(!!d.pret));
      return;
    }
    const fin = d.id !== undefined ? demandes.current.get(d.id) : undefined;
    if (fin && d.id !== undefined) {
      demandes.current.delete(d.id);
      fin(String(d.texte || ''));
    }
  }, []);

  useImperativeHandle(ref, () => ({
    lire: async (uri) => {
      try {
        // Photo réduite à 1 600 px de large : lecture plus juste et plus rapide.
        const contexte = ImageManipulator.manipulate(uri);
        contexte.resize({ width: 1600 });
        const image = await (await contexte.renderAsync()).saveAsync({ compress: 0.85, format: SaveFormat.JPEG, base64: true });
        if (!image.base64) return '';

        setActif(true);
        if (!pret.current) {
          const charge = await new Promise<boolean>((ok) => {
            enAttente.current.push(ok);
            setTimeout(() => ok(false), 20000);
          });
          if (!charge) return '';
        }
        const id = ++compteur.current;
        const donnees = `data:image/jpeg;base64,${image.base64}`;
        return await new Promise<string>((ok) => {
          demandes.current.set(id, ok);
          setTimeout(() => {
            if (demandes.current.delete(id)) ok('');
          }, DELAI_MAX_MS);
          vue.current?.injectJavaScript(`window.lireRecu(${id}, ${JSON.stringify(donnees)}); true;`);
        });
      } catch {
        return '';
      }
    },
  }), []);

  if (!actif) return null;
  return (
    <View style={{ width: 1, height: 1, opacity: 0, position: 'absolute' }} pointerEvents="none">
      <WebView
        ref={vue}
        source={{ html, baseUrl: `${SITE}/` }}
        originWhitelist={['*']}
        javaScriptEnabled
        onMessage={surMessage}
        onContentProcessDidTerminate={() => {
          pret.current = false;
          vue.current?.reload();
        }}
      />
    </View>
  );
});

export default LecteurRecu;
