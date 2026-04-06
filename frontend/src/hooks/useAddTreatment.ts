import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '../api/client'

interface AddTreatmentPayload {
  patientId: string
  treatmentId: string
  drugCisCode: string
  drugDenomination: string
  activeSubstances: string[]
  dose: string
  frequency: string
  route: string
}

export function useAddTreatment() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (payload: AddTreatmentPayload) => {
      await api.post(`/api/patients/${payload.patientId}/treatments`, {
        treatmentId: payload.treatmentId,
        drugCisCode: payload.drugCisCode,
        drugDenomination: payload.drugDenomination,
        activeSubstances: payload.activeSubstances,
        dose: payload.dose,
        frequency: payload.frequency,
        route: payload.route,
      })
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: ['treatments', variables.patientId] })
      void queryClient.invalidateQueries({ queryKey: ['interactions', variables.patientId] })
      void queryClient.invalidateQueries({ queryKey: ['alerts', variables.patientId] })
    },
  })
}
