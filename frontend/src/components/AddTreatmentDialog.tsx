import { useState } from 'react'
import {
  Dialog, DialogTitle, DialogContent, DialogActions,
  Button, TextField, Stack, Typography,
} from '@mui/material'
import type { DrugSearchResult } from '../hooks/useDrugSearch'

interface Props {
  drug: DrugSearchResult | null
  onClose: () => void
  onSubmit: (data: {
    dose: string
    frequency: string
    route: string
  }) => void
  isLoading: boolean
}

export default function AddTreatmentDialog({ drug, onClose, onSubmit, isLoading }: Props) {
  const [dose, setDose] = useState('')
  const [frequency, setFrequency] = useState('')
  const [route, setRoute] = useState('')

  if (!drug) return null

  const canSubmit = dose.trim() !== '' && frequency.trim() !== '' && route.trim() !== ''

  const handleSubmit = () => {
    onSubmit({ dose: dose.trim(), frequency: frequency.trim(), route: route.trim() })
    setDose('')
    setFrequency('')
    setRoute('')
  }

  return (
    <Dialog open={!!drug} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Ajouter un traitement</DialogTitle>
      <DialogContent>
        <Typography variant="subtitle1" sx={{ mb: 2, fontWeight: 600 }}>
          {drug.denomination}
        </Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 3 }}>
          Substances : {drug.activeSubstances.join(', ')}
        </Typography>
        <Stack spacing={2}>
          <TextField
            label="Dose"
            placeholder="Ex: 5 mg"
            value={dose}
            onChange={(e) => setDose(e.target.value)}
            fullWidth
          />
          <TextField
            label="Frequence"
            placeholder="Ex: 1 fois par jour"
            value={frequency}
            onChange={(e) => setFrequency(e.target.value)}
            fullWidth
          />
          <TextField
            label="Voie d'administration"
            placeholder="Ex: orale"
            value={route}
            onChange={(e) => setRoute(e.target.value)}
            fullWidth
          />
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={isLoading}>Annuler</Button>
        <Button
          variant="contained"
          onClick={handleSubmit}
          disabled={!canSubmit || isLoading}
        >
          {isLoading ? 'Ajout en cours...' : 'Ajouter'}
        </Button>
      </DialogActions>
    </Dialog>
  )
}
