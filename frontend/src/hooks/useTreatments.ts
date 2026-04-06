import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'

export interface Treatment {
  treatmentId: string
  cisCode: string
  denomination: string
  activeSubstances: string[]
  dose: string
  frequency: string
  route: string
  status: string
}

export function useTreatments(patientId: string) {
  return useQuery<Treatment[]>({
    queryKey: ['treatments', patientId],
    queryFn: async () => {
      const { data } = await api.get<Treatment[]>(`/api/patients/${patientId}/treatments`)
      return data
    },
  })
}
