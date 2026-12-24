import { ref } from 'vue';

/**
 * L'API tourne sur une offre qui s'endort après quelques minutes sans
 * trafic, et met de trente à cinquante secondes à se réveiller. La première
 * requête de la journée tombait alors en erreur réseau, et le fil affichait
 * « n'a pas pu être chargé » alors qu'il suffisait d'attendre.
 *
 * Une lecture qui échoue sans réponse, ou sur une passerelle qui n'a pas
 * encore de service derrière elle, est donc retentée plusieurs fois avec un
 * délai croissant. Pendant ce temps, `apiWaking` passe à vrai pour que
 * l'interface dise ce qui se passe.
 */
export const apiWaking = ref(false);

let delays = [2000, 4000, 8000, 15000, 20000];
let pending = 0;

/** Pour les tests : des délais courts. */
export function setWakeDelays(values) {
  delays = values;
}

const RETRYABLE_STATUS = [502, 503, 504];

export function shouldRetry(error) {
  const config = error?.config;
  if (!config) return false;
  if ((config.method ?? 'get').toLowerCase() !== 'get') return false;
  if ((config.__wakeAttempt ?? 0) >= delays.length) return false;
  if (error.code === 'ERR_CANCELED') return false;

  const status = error.response?.status;
  return !error.response || RETRYABLE_STATUS.includes(status);
}

/**
 * Installe la relance sur une instance axios.
 */
export function installWakeRetry(instance) {
  instance.interceptors.response.use(
    (response) => {
      if (response.config?.__wakeAttempt) settle();
      return response;
    },
    async (error) => {
      if (!shouldRetry(error)) {
        if (error?.config?.__wakeAttempt) settle();
        return Promise.reject(error);
      }

      const config = error.config;
      const attempt = config.__wakeAttempt ?? 0;
      if (attempt === 0) {
        pending += 1;
        apiWaking.value = true;
      }
      config.__wakeAttempt = attempt + 1;

      await new Promise((resolve) => setTimeout(resolve, delays[attempt]));
      return instance.request(config);
    }
  );
}

function settle() {
  pending = Math.max(0, pending - 1);
  if (pending === 0) apiWaking.value = false;
}
