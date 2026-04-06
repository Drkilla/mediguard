import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '../api/client'

interface StopTreatmentPayload {
  patientId: string
  treatmentId: string
  reason: string
  stoppedBy: string
}

export function useStopTreatment() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (payload: StopTreatmentPayload) => {
      await api.post(
        `/api/patients/${payload.patientId}/treatments/${payload.treatmentId}/stop`,
        { reason: payload.reason, stoppedBy: payload.stoppedBy },
      )
    },
    onSuccess: (_data, variables) => {
      void queryClient.invalidateQueries({ queryKey: ['treatments', variables.patientId] })
      void queryClient.invalidateQueries({ queryKey: ['interactions', variables.patientId] })
      void queryClient.invalidateQueries({ queryKey: ['alerts', variables.patientId] })
    },
  })
}
