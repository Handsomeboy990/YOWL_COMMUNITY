<!-- eslint-disable vue/multi-word-component-names -->
<template>
  <div class="min-h-screen bg-gray-50 px-4 py-10">
    <div class="mx-auto w-full max-w-xl bg-white border border-gray-200 rounded-2xl p-6 sm:p-8">
      <p v-if="chargement" class="text-sm text-gray-600">Chargement…</p>

      <template v-else-if="!demande">
        <h1 class="font-poppins font-bold text-xl text-blue-night">Lien non valable</h1>
        <p class="mt-2.5 text-sm text-gray-600">{{ message }}</p>
      </template>

      <template v-else>
        <h1 class="font-poppins font-bold text-xl text-blue-night">{{ titre }}</h1>
        <p class="mt-2.5 text-sm text-gray-700 leading-relaxed">
          {{ demande.member.fullname }} (@{{ demande.member.username }}) a créé un compte sur
          {{ demande.community }} et a indiqué votre adresse comme celle d'un parent.
        </p>

        <template v-if="demande.status === 'pending' && !reponse">
          <h2 class="mt-6 font-poppins font-semibold text-base text-blue-night">Ce que fait {{ demande.community }}</h2>
          <p class="mt-1.5 text-sm text-gray-700 leading-relaxed">
            Les membres publient des avis sur des liens, les commentent et réagissent à ceux des autres.
            Les avis et les commentaires sont publics.
          </p>

          <h2 class="mt-5 font-poppins font-semibold text-base text-blue-night">Ce qui est gardé</h2>
          <ul class="mt-1.5 list-disc pl-5 text-sm text-gray-700 space-y-1">
            <li>Le pseudo, le nom affiché, l'email, la date de naissance et la photo si elle est ajoutée.</li>
            <li>Les avis, commentaires et réactions publiés.</li>
            <li>Votre adresse, la date et l'adresse IP de votre réponse, comme preuve de votre accord.</li>
          </ul>
          <p class="mt-2 text-sm text-gray-700 leading-relaxed">
            La date de naissance n'est jamais affichée, et le profil d'un mineur n'apparaît pas dans les moteurs de recherche.
            Rien n'est vendu ni utilisé pour de la publicité. Le détail est sur la page
            <router-link to="/confidentialite" class="text-orange-text underline underline-offset-2">Confidentialité</router-link>.
          </p>

          <h2 class="mt-5 font-poppins font-semibold text-base text-blue-night">Votre choix</h2>
          <p class="mt-1.5 text-sm text-gray-700 leading-relaxed">
            Si vous acceptez, le compte peut publier. Vous pourrez retirer votre accord à tout moment avec le lien de l'email de confirmation.
            Si vous refusez, le compte est supprimé tout de suite.
          </p>

          <div class="mt-6 flex flex-col sm:flex-row gap-2.5">
            <BaseButton variant="primary" :loading="envoi === 'accepter'" :disabled="!!envoi" class="sm:w-48" @click="repondre('accepter')">
              J'accepte
            </BaseButton>
            <BaseButton variant="night" :loading="envoi === 'refuser'" :disabled="!!envoi" class="sm:w-48" @click="repondre('refuser')">
              Je refuse
            </BaseButton>
          </div>
        </template>

        <template v-else-if="demande.status === 'granted' && !reponse">
          <p class="mt-4 text-sm text-gray-700 leading-relaxed">
            Vous avez donné votre accord. Si vous le retirez, le compte et ses publications sont supprimés.
          </p>
          <BaseButton class="mt-6 sm:w-56" variant="night" :loading="envoi === 'retirer'" :disabled="!!envoi" @click="repondre('retirer')">
            Retirer mon accord
          </BaseButton>
        </template>

        <p v-else class="mt-4 text-sm text-gray-700 leading-relaxed">{{ reponse || message }}</p>
      </template>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import BaseButton from '@/components/ui/BaseButton.vue';
import api from '@/services/apiService';
import { apiErrorMessage } from '@/composables/useNotify';
import { useConfirm } from '@/composables/useConfirm';

// Page ouverte par le parent depuis l'email, sans compte. Code du numerique du
// Benin, article 446 : l'accord d'un parent pour le compte d'un mineur.
const route = useRoute();
const confirm = useConfirm();
const chargement = ref(true);
const demande = ref(null);
const message = ref('');
const reponse = ref('');
const envoi = ref('');

const titre = computed(() => {
  if (!demande.value) return '';
  return {
    pending: 'Votre accord est demandé',
    granted: 'Accord donné',
    refused: 'Accord refusé',
    revoked: 'Accord retiré',
    expired: 'Lien expiré',
  }[demande.value.status] ?? 'Accord parental';
});

onMounted(async () => {
  try {
    const { data } = await api.get(`/accord-parental/${route.params.token}`);
    demande.value = data.data;
    if (data.data.status === 'expired') {
      message.value = "Ce lien a expiré. L'enfant peut renvoyer une demande depuis son compte.";
    } else if (['refused', 'revoked'].includes(data.data.status)) {
      message.value = 'Votre réponse est enregistrée, et le compte a été supprimé.';
    }
  } catch (err) {
    message.value = apiErrorMessage(err, "Ce lien n'est pas valable, ou le compte a déjà été supprimé.");
  } finally {
    chargement.value = false;
  }
});

// Un refus et un retrait suppriment le compte : la question est posée avant.
async function repondre(action) {
  if (action !== 'accepter') {
    const ok = await confirm({
      title: action === 'refuser' ? 'Refuser et supprimer le compte ?' : 'Retirer votre accord ?',
      message: 'Le compte et ses publications seront supprimés. Cette action est définitive.',
      confirmLabel: action === 'refuser' ? 'Refuser' : 'Retirer',
      tone: 'danger',
    });
    if (!ok) return;
  }
  envoi.value = action;
  try {
    const { data } = await api.post(`/accord-parental/${route.params.token}/${action}`);
    reponse.value = data.message;
  } catch (err) {
    reponse.value = apiErrorMessage(err, "Ce lien n'est plus valable.");
  } finally {
    envoi.value = '';
  }
}
</script>
