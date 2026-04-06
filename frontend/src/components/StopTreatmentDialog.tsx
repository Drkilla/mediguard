import { useState } from 'react'
import {
  Dialog, DialogTitle, DialogContent, DialogActions,
  Button, TextField,
} from '@mui/material'

interface Props {
  open: boolean
  treatmentName: string
  onClose: () => void
  onSubmit: (reason: string) => void
  isLoading: boolean
}

export default function StopTreatmentDialog({ open, treatmentName, onClose, onSubmit, isLoading }: Props) {
  const [reason, setReason] = useState('')

  const handleSubmit = () => {
    onSubmit(reason.trim())
    setReason('')
  }

  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Arreter le traitement</DialogTitle>
      <DialogContent>
        <strong>{treatmentName}</strong>
        <TextField
          label="Motif d'arret"
          placeholder="Ex: Effet indesirable, fin de prescription..."
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          fullWidth
          multiline
          rows={3}
          sx={{ mt: 2 }}
        />
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={isLoading}>Annuler</Button>
        <Button
          variant="contained"
          color="error"
          onClick={handleSubmit}
          disabled={reason.trim() === '' || isLoading}
        >
          {isLoading ? 'Arret en cours...' : 'Confirmer l\'arret'}
        </Button>
      </DialogActions>
    </Dialog>
  )
}
