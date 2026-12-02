import { Redirect } from 'expo-router';
import { config, isWhiteLabel } from '../src/config';
import { useSession } from '../src/session';
import { Loading } from '../src/ui';

/** Entry: login, then the dedicated company (white-label) or the multi-company wallet (shared ORYVO App). */
export default function Index() {
  const { ready, me, pinned } = useSession();
  if (!ready) return <Loading />;
  if (!me) return <Redirect href="/login" />;
  if (isWhiteLabel) return <Redirect href={{ pathname: '/company/[id]', params: { id: config.tenantId! } }} />;
  if (pinned) return <Redirect href={{ pathname: '/company/[id]', params: { id: pinned } }} />;
  return <Redirect href="/wallet" />;
}
