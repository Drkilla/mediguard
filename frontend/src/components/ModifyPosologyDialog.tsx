import { useState } from 'react'
import {
  Dialog, DialogTitle, DialogContent, DialogActions,
  Button, TextField, Stack,
} from '@mui/material'
import type { Treatment } from '../hooks/useTreatments'

interface Props {
  treatment: Treatment | null
  onClose: () => void
  onSubmit: (data: { dose: string; frequency: string; route: string; reason: string }) => void
  isLoading: boolean
}

export default function ModifyPosologyDialog({ treatment, onClose, onSubmit, isLoading }: Props) {
  const [dose, setDose] = useState('')
  const [frequency, setFrequency] = useState('')
  const [route, setRoute] = useState('')
  const [reason, setReason] = useState('')

  if (!treatment) return null

  const canSubmit = dose.trim() !== '' && frequency.trim() !== '' && route.trim() !== '' && reason.trim() !== ''

  const handleSubmit = () => {
    onSubmit({
      dose: dose.trim(),
      frequency: frequency.trim(),
      route: route.trim(),
      reason: reason.trim(),
    })
    setDose('')
    setFrequency('')
    setRoute('')
    setReason('')
  }

  return (
    <Dialog open={!!treatment} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Modifier la posologie</DialogTitle>
      <DialogContent>
        <strong>{treatment.denomination}</strong>
        <Stack spacing={2} sx={{ mt: 2 }}>
          <TextField
            label="Nouvelle dose"
            placeholder={treatment.dose}
            value={dose}
            onChange={(e) => setDose(e.target.value)}
            fullWidth
          />
          <TextField
            label="Nouvelle frequence"
            placeholder={treatment.frequency}
            value={frequency}
            onChange={(e) => setFrequency(e.target.value)}
            fullWidth
          />
          <TextField
            label="Voie d'administration"
            placeholder={treatment.route}
            value={route}
            onChange={(e) => setRoute(e.target.value)}
            fullWidth
          />
          <TextField
            label="Motif de modification"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            fullWidth
            multiline
            rows={2}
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
          {isLoading ? 'Modification...' : 'Modifier'}
        </Button>
      </DialogActions>
    </Dialog>
  )
}
