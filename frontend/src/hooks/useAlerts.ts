import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'

export interface Alert {
  alertId: string
  patientId: string
  substanceA: string
  substanceB: string
  severity: string
  clinicalRisk: string
  status: string
}

export function useAlerts(patientId: string) {
  return useQuery<Alert[]>({
    queryKey: ['alerts', patientId],
    queryFn: async () => {
      const { data } = await api.get<Alert[]>(`/api/patients/${patientId}/alerts`)
      return data
    },
    refetchInterval: 3000,
  })
}
