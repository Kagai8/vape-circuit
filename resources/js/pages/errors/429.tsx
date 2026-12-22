import { ErrorPage } from '@/components/error-page';

export default function TooManyRequestsPage() {
    return <ErrorPage status={429} />;
}
