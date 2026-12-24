<template>
  <Transition name="wake">
    <div
      v-if="apiWaking"
      role="status"
      aria-live="polite"
      class="fixed left-1/2 -translate-x-1/2 top-20 z-[60] max-w-[calc(100%-2rem)] flex items-center gap-3 px-4 py-3 rounded-md bg-blue-night text-white text-sm shadow-lg"
    >
      <span class="wake-dot shrink-0 w-2 h-2 bg-orange-primary" aria-hidden="true"></span>
      <span>{{ t('common.serverWaking') }}</span>
    </div>
  </Transition>
</template>

<script setup>
import { useI18n } from 'vue-i18n';
import { apiWaking } from '@/services/apiWake';

const { t } = useI18n();
</script>

<style scoped>
.wake-enter-active,
.wake-leave-active {
  transition: opacity 0.2s ease;
}
.wake-enter-from,
.wake-leave-to {
  opacity: 0;
}

.wake-dot {
  animation: wake-pulse 1.2s ease-in-out infinite;
}

@keyframes wake-pulse {
  0%,
  100% {
    opacity: 0.3;
  }
  50% {
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .wake-dot {
    animation: none;
  }
}
</style>
