export type KpiTrend = 'up' | 'down' | 'neutral';

export type KpiAccent =
    | 'blue'
    | 'emerald'
    | 'amber'
    | 'rose'
    | 'indigo'
    | 'slate';

export type KpiIconKey =
    | 'orders'
    | 'in-progress'
    | 'pending'
    | 'completed'
    | 'delayed'
    | 'utilisation';

export interface DashboardKpi {
    id: string;
    label: string;
    value: string;
    delta: string;
    trend: KpiTrend;
    accent: KpiAccent;
    icon: KpiIconKey;
}

export type ProductionChartMode = '7d' | 'shift';

export interface ProductionChartPoint {
    label: string;
    planned: number;
    completed: number;
    efficiency: number;
}

export interface StatusBreakdownItem {
    id: string;
    label: string;
    count: number;
    percentage: number;
    barClass: string;
    dotClass: string;
    textClass: string;
}

export type MachineStatus = 'Running' | 'Idle' | 'Maintenance';

export interface MachinePerformanceItem {
    id: string;
    code: string;
    name: string;
    line: string;
    oee: number;
    uptime: number;
    status: MachineStatus;
}

export type ProductionOrderStatus =
    | 'In Progress'
    | 'Pending'
    | 'Completed'
    | 'Delayed';

export interface RecentProductionOrder {
    orderId: string;
    product: string;
    batchQty: string;
    line: string;
    dueDate: string;
    status: ProductionOrderStatus;
}

export type ActivityType =
    | 'completed'
    | 'started'
    | 'quality'
    | 'alert'
    | 'maintenance';

export interface ProductionActivity {
    id: string;
    title: string;
    description: string;
    timestamp: string;
    operator: string;
    type: ActivityType;
}

export type NotificationSeverity = 'info' | 'warning' | 'success';

export interface DemoNotification {
    id: string;
    title: string;
    message: string;
    time: string;
    severity: NotificationSeverity;
    unread: boolean;
}
