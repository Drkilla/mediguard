import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, DEMO_USER_ID } from '../api/client'

export function useAcknowledgeAlert(patientId: string) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (alertId: string) => {
      await api.post(`/api/alerts/${alertId}/acknowledge`, {
        userId: DEMO_USER_ID,
      })
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['alerts', patientId] })
    },
  })
}
