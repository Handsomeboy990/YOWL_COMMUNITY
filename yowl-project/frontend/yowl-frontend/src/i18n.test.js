import { describe, it, expect, afterEach, vi } from 'vitest';
import { resolveLocale } from './i18n';

/**
 * Un navigateur réglé en anglais recevait une page à moitié traduite. Le
 * français reste la langue par défaut ; l'anglais se choisit.
 */
describe('resolveLocale', () => {
  afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
  });

  it('reste en français pour un navigateur réglé en anglais', () => {
    vi.spyOn(navigator, 'language', 'get').mockReturnValue('en-US');
    expect(resolveLocale()).toBe('fr');
  });

  it('suit le choix enregistré de la personne', () => {
    localStorage.setItem('yowl.locale', 'en');
    expect(resolveLocale()).toBe('en');
  });

  it('ignore une langue enregistrée qui n’est pas prise en charge', () => {
    localStorage.setItem('yowl.locale', 'de');
    expect(resolveLocale()).toBe('fr');
  });
});
