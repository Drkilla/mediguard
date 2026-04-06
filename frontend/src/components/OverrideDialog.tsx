import { useState } from 'react'
import {
  Dialog, DialogTitle, DialogContent, DialogActions,
  Button, TextField, Typography,
} from '@mui/material'

interface Props {
  open: boolean
  onClose: () => void
  onSubmit: (justification: string) => void
  isLoading: boolean
}

export default function OverrideDialog({ open, onClose, onSubmit, isLoading }: Props) {
  const [justification, setJustification] = useState('')

  const charCount = justification.length
  const canSubmit = charCount >= 50

  const handleSubmit = () => {
    onSubmit(justification.trim())
    setJustification('')
  }

  return (
    <Dialog open={open} onClose={onClose} maxWidth="sm" fullWidth>
      <DialogTitle>Surcharger l'alerte</DialogTitle>
      <DialogContent>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
          Justification clinique requise (minimum 50 caracteres).
        </Typography>
        <TextField
          label="Justification"
          value={justification}
          onChange={(e) => setJustification(e.target.value)}
          fullWidth
          multiline
          rows={4}
          helperText={`${charCount}/50 caracteres minimum`}
          error={charCount > 0 && charCount < 50}
        />
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={isLoading}>Annuler</Button>
        <Button
          variant="contained"
          color="warning"
          onClick={handleSubmit}
          disabled={!canSubmit || isLoading}
        >
          {isLoading ? 'En cours...' : 'Confirmer la surcharge'}
        </Button>
      </DialogActions>
    </Dialog>
  )
}
