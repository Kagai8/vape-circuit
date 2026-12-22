import { ErrorPage } from '@/components/error-page';

export default function ForbiddenPage() {
    return <ErrorPage status={403} />;
}
