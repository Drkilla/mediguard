import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'

export interface Interaction {
  substanceA: string
  substanceB: string
  severity: string
  clinicalRisk: string
  mechanism: string | null
  recommendation: string
  matchType: string
}

export function useInteractions(patientId: string) {
  return useQuery<Interaction[]>({
    queryKey: ['interactions', patientId],
    queryFn: async () => {
      const { data } = await api.get<Interaction[]>(`/api/patients/${patientId}/interactions`)
      return data
    },
    refetchInterval: 3000,
  })
}
