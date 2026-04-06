import { useQuery } from '@tanstack/react-query'
import { api } from '../api/client'

export interface DrugSearchResult {
  cisCode: string
  denomination: string
  activeSubstances: string[]
}

export function useDrugSearch(query: string) {
  return useQuery<DrugSearchResult[]>({
    queryKey: ['drugs', 'search', query],
    queryFn: async () => {
      const { data } = await api.get<DrugSearchResult[]>('/api/drugs/search', {
        params: { q: query },
      })
      return data
    },
    enabled: query.length >= 2,
    staleTime: 30_000,
  })
}
