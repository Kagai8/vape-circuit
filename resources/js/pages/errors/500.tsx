import { ErrorPage } from '@/components/error-page';

export default function ServerErrorPage() {
    return <ErrorPage status={500} />;
}
