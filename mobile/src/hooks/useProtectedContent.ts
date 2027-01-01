import { usePreventScreenCapture } from 'expo-screen-capture';

/**
 * Questions, answers and notes are paid content: while a screen that shows them is open, screenshots and
 * screen recording are blocked (Android: FLAG_SECURE; iOS: recordings and mirroring show a blank screen).
 * Needs no permission. The `key` keeps one screen from re-allowing capture while another still blocks it.
 */
export function useProtectedContent(key: string) {
  usePreventScreenCapture(key);
}
