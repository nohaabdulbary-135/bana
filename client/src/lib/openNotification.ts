import { router } from 'expo-router';

import type { AppNotification } from './api';

/** The screen a notification is about, from the inbox or from a tap on the phone's notification. */
export function openNotification(data: AppNotification['data']) {
  if (data.type === 'order' && data.number) router.push({ pathname: '/order/[number]', params: { number: data.number } });
  else if (data.type === 'prescription') router.push('/prescriptions');
  // `topic` and `staff` come with chat replies; without them the general technician thread opens.
  else if (data.type === 'chat') router.push({ pathname: '/chat', params: { with: data.topic === 'doctor' ? 'doctor' : 'technician', staff: String(data.staff ?? 0) } });
  else if (data.type === 'offers') router.navigate({ pathname: '/store', params: { sale: '1' } });
  else router.push('/notifications');
}
