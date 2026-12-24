<template>
  <div v-if="enAttente" class="w-full bg-amber-50 border-b border-amber-200">
    <!-- Un membre de moins de 18 ans lit sans publier tant qu'un parent n'a
         pas accepté son compte (Code du numérique du Bénin, article 446). Le
         serveur refuse la publication : ce rappel dit pourquoi. -->
    <div class="w-full px-3 md:px-6 py-2.5 flex flex-wrap items-center justify-between gap-2.5">
      <p class="flex items-start gap-2.5 text-sm text-amber-900">
        <Icon name="circle-exclamation" :size="16" class="mt-0.5 shrink-0" aria-hidden="true" />
        <span>
          Ton compte attend l'accord d'un parent<template v-if="etat?.guardian_email">, demandé à {{ etat.guardian_email }}</template>.
          Tu peux lire, mais pas encore publier ni commenter.
          <template v-if="echeance">Sans réponse avant le {{ echeance }}, le compte sera supprimé.</template>
        </span>
      </p>

      <BaseButton variant="night" size="sm" :shine="false" @click="ouvert = !ouvert">
        Renvoyer la demande
      </BaseButton>
    </div>

    <form v-if="ouvert" class="w-full px-3 md:px-6 pb-3 flex flex-wrap items-end gap-2.5" @submit.prevent="renvoyer">
      <BaseInput
        v-model="email"
        class="flex-1 min-w-60"
        label="Email du parent, à changer si besoin"
        type="email"
        placeholder="parent@exemple.com"
        icon="envelope"
      />
      <BaseButton type="submit" variant="primary" size="sm" :loading="envoi">Envoyer</BaseButton>
    </form>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';

import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import Icon from '@/components/ui/Icon.vue';
import api from '@/services/apiService';
import { apiErrorMessage, useNotify } from '@/composables/useNotify';
import { useUserStore } from '@/stores/user';

const userStore = useUserStore();
const notify = useNotify();

const etat = ref(null);
const ouvert = ref(false);
const email = ref('');
const envoi = ref(false);

const enAttente = computed(() => userStore.isAuthenticated && userStore.user?.parental_consent_required === true);

const echeance = computed(() =>
  etat.value?.deadline
    ? new Date(etat.value.deadline).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
    : ''
);

async function charger() {
  try {
    const { data } = await api.get('/accord-parental');
    etat.value = data.data;
  } catch {
    etat.value = null;
  }
}

watch(enAttente, (oui) => { if (oui) charger(); }, { immediate: true });

async function renvoyer() {
  envoi.value = true;
  try {
    const { data } = await api.post('/accord-parental/renvoyer', { guardian_email: email.value.trim() || null });
    notify.success(data.message);
    ouvert.value = false;
    email.value = '';
    await charger();
  } catch (err) {
    notify.error(apiErrorMessage(err, "La demande n'a pas pu être renvoyée."));
  } finally {
    envoi.value = false;
  }
}
</script>
