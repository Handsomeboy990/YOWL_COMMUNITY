<template>
  <div>
    <div class="min-h-screen w-full flex bg-white">
      <!-- Panneau marque -->
      <div class="hidden lg:flex w-1/2 relative bg-blue-night items-center justify-center overflow-hidden">
        <div class="auth-blob auth-blob-1" aria-hidden="true"></div>
        <div class="auth-blob auth-blob-2" aria-hidden="true"></div>

        <div class="relative z-10 max-w-md px-12">
          <div
            class="w-20 h-20 rounded-3xl bg-gradient-to-br from-orange-primary to-orange-primary-dark grid place-items-center text-white text-3xl shadow-2xl shadow-orange-primary/40 -rotate-3 animate-fade-in-up"
          >
            <Icon name="bullhorn" />
          </div>
          <h2 class="mt-8 font-poppins font-extrabold text-3xl text-white leading-snug animate-fade-in-up animation-delay-200">
            Exprime-toi librement
          </h2>
          <p class="mt-4 text-white/70 leading-relaxed animate-fade-in-up animation-delay-400">
            {{ t('auth.signupPitch') }}
          </p>

          <ul class="mt-10 space-y-4 animate-fade-in-up animation-delay-400">
            <li v-for="perk in perks" :key="perk" class="flex items-center gap-3 text-white/80">
              <span class="w-7 h-7 rounded-full bg-orange-primary/20 text-orange-text grid place-items-center text-xs">
                <Icon name="check" />
              </span>
              {{ perk }}
            </li>
          </ul>
        </div>
      </div>

      <!-- Panneau formulaire -->
      <div class="w-full lg:w-1/2 flex flex-col justify-center px-6 sm:px-12 xl:px-24 py-10">
        <router-link to="/" class="inline-flex items-center gap-2.5 mb-8 w-max">
          <img src="@/assets/logo.png" alt="Logo YOWL" class="h-12" />
          <span class="font-poppins font-extrabold text-2xl text-blue-night">YOWL</span>
        </router-link>

        <div class="max-w-md w-full mx-auto lg:mx-0 animate-fade-in-up">
          <h1 class="font-poppins font-extrabold text-3xl md:text-4xl text-blue-night">
            Rejoins l'aventure
          </h1>
          <p class="text-gray-500 mt-3 mb-8">
            {{ t('auth.alreadyMember') }}
            <router-link to="/login" class="text-orange-text font-semibold hover:underline">
              Connecte-toi
            </router-link>
          </p>

          <form class="space-y-4" @submit.prevent="submitForm">
            <Transition name="shake">
              <div
                v-if="errorMessage"
                class="flex items-start gap-3 rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-600"
                role="alert"
              >
                <Icon name="circle-exclamation" class="mt-0.5" aria-hidden="true" />
                <span>{{ errorMessage }}</span>
              </div>
            </Transition>

            <div class="grid sm:grid-cols-2 gap-4">
              <BaseInput
                v-model="form.firstname"
                :label="t('auth.firstName')"
                placeholder="Jean"
                icon="user"
                autocomplete="given-name"
                required
              />
              <BaseInput
                v-model="form.lastname"
                label="Nom"
                placeholder="Dupont"
                icon="user"
                autocomplete="family-name"
                required
              />
            </div>

            <BaseInput
              v-model="form.username"
              label="Pseudo"
              placeholder="Le_J0k3r"
              icon="at"
              :hint="t('auth.visibleToAll')"
              required
            />

            <BaseInput
              v-model="form.email"
              label="Adresse email"
              type="email"
              placeholder="toi@exemple.com"
              icon="envelope"
              autocomplete="email"
              required
            />

            <BaseInput
              v-model="form.birthdate"
              label="Date de naissance"
              type="date"
              icon="calendar"
              :hint="t('auth.ageRule')"
              required
            />

            <!-- Moins de 18 ans : un parent accepte le compte (Code du
                 numerique du Benin, article 446). -->
            <BaseInput
              v-if="isMinor"
              v-model="form.guardian_email"
              :label="t('auth.guardianEmail')"
              type="email"
              placeholder="parent@exemple.com"
              icon="envelope"
              :hint="t('auth.guardianHint')"
              required
            />

            <div class="grid sm:grid-cols-2 gap-4">
              <BaseInput
                v-model="form.password"
                label="Mot de passe"
                type="password"
                :placeholder="t('auth.passwordHint')"
                icon="lock"
                autocomplete="new-password"
                required
              />
              <BaseInput
                v-model="form.password_confirmation"
                label="Confirmation"
                type="password"
                placeholder="Confirme-le"
                icon="lock"
                autocomplete="new-password"
                required
              />
            </div>

            <BaseCheckbox v-model="form.agreeTerms">
              J'ai lu et j'accepte la
              <router-link to="/policy" class="text-orange-text font-semibold hover:underline">
                {{ t('auth.charterLink') }}
              </router-link>
            </BaseCheckbox>

            <BaseButton type="submit" variant="night" size="lg" block :loading="loading">
              {{ t('auth.createAccount') }}
            </BaseButton>
          </form>
        </div>
      </div>
    </div>

    <MailVerificationModal
      :isOpen="isMailModalOpen"
      :email="registeredEmail"
      :error="verificationError"
      :loading="verifying"
      @close="isMailModalOpen = false"
      @resend="handleResendCode"
      @verify="submitVerifyCode"
    />

    <Transition name="toast">
      <div
        v-if="verificationSuccess"
        class="fixed top-8 left-1/2 -translate-x-1/2 flex items-center gap-3 bg-emerald-500 text-white px-6 py-3 rounded-xl shadow-xl z-[110]"
      >
        <Icon name="circle-check" />
        {{ t('auth.verified') }}
      </div>
    </Transition>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useUserStore } from '@/stores/user';
import MailVerificationModal from '@/components/layouts/MailVerificationModal.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue';

import Icon from '@/components/ui/Icon.vue';
const { t } = useI18n();

const userStore = useUserStore();
const router = useRouter();

const perks = computed(() => [
  t('auth.perkFree'),
  t('auth.perkUnlimited'),
  t('auth.perkModerated'),
]);

const isMailModalOpen = ref(false);
const registeredEmail = ref('');
const loading = ref(false);
const errorMessage = ref('');

const form = ref({
  firstname: '',
  lastname: '',
  username: '',
  email: '',
  birthdate: '',
  guardian_email: '',
  password: '',
  password_confirmation: '',
  agreeTerms: false,
});

function calculateAge(dateString) {
  const today = new Date();
  const birthDate = new Date(dateString);
  let age = today.getFullYear() - birthDate.getFullYear();
  const months = today.getMonth() - birthDate.getMonth();
  if (months < 0 || (months === 0 && today.getDate() < birthDate.getDate())) {
    age--;
  }
  return age;
}

const isMinor = computed(() => !!form.value.birthdate && calculateAge(form.value.birthdate) < 18);

const validate = () => {
  if (!form.value.firstname.trim() || form.value.firstname.trim().length < 2) {
    return 'Le prénom doit contenir au moins 2 caractères.';
  }
  if (!form.value.lastname.trim() || form.value.lastname.trim().length < 2) {
    return 'Le nom doit contenir au moins 2 caractères.';
  }
  if (!form.value.username.trim() || form.value.username.trim().length < 3) {
    return 'Le pseudo doit contenir au moins 3 caractères.';
  }
  if (!form.value.email.trim()) {
    return "L'adresse email est obligatoire.";
  }
  if (!form.value.birthdate) {
    return 'La date de naissance est obligatoire.';
  }
  const age = calculateAge(form.value.birthdate);
  if (Number.isNaN(age) || age < 0 || age > 120 || new Date(form.value.birthdate) > new Date()) {
    return 'La date de naissance ne semble pas correcte.';
  }
  if (isMinor.value) {
    const parent = form.value.guardian_email.trim().toLowerCase();
    if (!parent) {
      return "Comme tu as moins de 18 ans, indique l'adresse email d'un parent : il devra accepter ton compte.";
    }
    if (parent === form.value.email.trim().toLowerCase()) {
      return "L'adresse du parent doit être différente de la tienne.";
    }
  }
  if (!form.value.password || form.value.password.length < 8) {
    return 'Le mot de passe doit contenir au moins 8 caractères.';
  }
  if (form.value.password !== form.value.password_confirmation) {
    return 'Les mots de passe ne correspondent pas.';
  }
  if (!form.value.agreeTerms) {
    return 'Tu dois accepter la charte de la communauté.';
  }
  return '';
};

const submitForm = async () => {
  errorMessage.value = validate();
  if (errorMessage.value) return;

  loading.value = true;
  try {
    const reponse = await userStore.registerUser(form.value);
    registeredEmail.value = form.value.email;

    // Le compte est créé même quand le code n'a pas pu partir : le serveur
    // répond alors 202 en le disant. Sans reprendre ce message, la fenêtre
    // s'ouvre et réclame un code qui n'existe nulle part, et la personne
    // attend un email qui ne viendra pas.
    if (reponse?.delivered === false) {
      verificationError.value = reponse.message;
    }

    isMailModalOpen.value = true;
  } catch (err) {
    errorMessage.value = translateError(err.message);
  } finally {
    loading.value = false;
  }
};

// Traduire les messages d'erreur les plus courants du backend
function translateError(message) {
  const map = {
    'The email has already been taken.': 'Cette adresse email est déjà utilisée.',
    'The username has already been taken.': 'Ce pseudo est déjà pris.',
  };
  return map[message] || message || "L'inscription a échoué. Réessaie.";
}

const verifying = ref(false);
const verificationError = ref('');
const verificationSuccess = ref(false);

const submitVerifyCode = async (code) => {
  verificationError.value = '';
  verifying.value = true;
  try {
    await userStore.verifyEmailCode({ email: registeredEmail.value, code });
    verificationSuccess.value = true;
    isMailModalOpen.value = false;
    setTimeout(() => {
      verificationSuccess.value = false;
      router.push('/login');
    }, 2000);
  } catch (err) {
    verificationError.value = err.message || 'La vérification a échoué.';
  } finally {
    verifying.value = false;
  }
};

const handleResendCode = async () => {
  verificationError.value = '';
  try {
    const reponse = await userStore.resendVerificationCode(registeredEmail.value);

    // Le serveur repond 202 avec delivered a faux quand le relais n'a pas
    // pris le message : le dire, plutot que de laisser attendre un code qui
    // ne viendra pas.
    if (reponse?.delivered === false) {
      verificationError.value = reponse.message;
    }
  } catch (err) {
    verificationError.value = err.message || "Le code n'a pas pu être renvoyé.";
  }
};
</script>

<style scoped>
.auth-blob {
  position: absolute;
  border-radius: 9999px;
  filter: blur(90px);
  animation: authBlobFloat 12s ease-in-out infinite alternate;
}
.auth-blob-1 {
  width: 420px;
  height: 420px;
  top: -120px;
  left: -100px;
  background: rgba(255, 107, 53, 0.3);
}
.auth-blob-2 {
  width: 360px;
  height: 360px;
  bottom: -100px;
  right: -110px;
  background: rgba(124, 92, 252, 0.28);
  animation-delay: 4s;
}

@keyframes authBlobFloat {
  from {
    transform: translate(0, 0) scale(1);
  }
  to {
    transform: translate(30px, -25px) scale(1.1);
  }
}

.shake-enter-active {
  animation: shakeIn 0.4s ease;
}
@keyframes shakeIn {
  0%, 100% { transform: translateX(0); }
  25% { transform: translateX(-6px); }
  50% { transform: translateX(5px); }
  75% { transform: translateX(-3px); }
}

.toast-enter-active,
.toast-leave-active {
  transition: all 0.4s ease;
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translate(-50%, -16px);
}
</style>
