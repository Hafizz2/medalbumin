import { Redirect } from 'expo-router';
import { useAuth } from '../store/auth';
import { useSettings } from '../store/settings';

/** Entry: welcome (language + create account / log in) → hub (pick a category) → that category's tabs. */
export default function Index() {
  const token = useAuth((s) => s.token);
  const locale = useSettings((s) => s.appLocale);
  const audience = useSettings((s) => s.audience);

  if (!locale || !token) return <Redirect href="/welcome" />;
  if (!audience) return <Redirect href="/hub" />;
  return <Redirect href="/(tabs)" />;
}
