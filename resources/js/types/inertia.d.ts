import type { SharedPageProps } from './index';

declare module '@inertiajs/core' {
    export interface PageProps extends SharedPageProps {}
}
