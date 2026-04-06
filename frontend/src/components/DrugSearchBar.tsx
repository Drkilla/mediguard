import { useState, useEffect } from 'react'
import { Autocomplete, TextField, CircularProgress } from '@mui/material'
import { useDrugSearch, type DrugSearchResult } from '../hooks/useDrugSearch'

interface Props {
  onSelect: (drug: DrugSearchResult) => void
}

export default function DrugSearchBar({ onSelect }: Props) {
  const [inputValue, setInputValue] = useState('')
  const [debouncedQuery, setDebouncedQuery] = useState('')

  useEffect(() => {
    const timer = setTimeout(() => setDebouncedQuery(inputValue), 300)
    return () => clearTimeout(timer)
  }, [inputValue])

  const { data: options = [], isLoading } = useDrugSearch(debouncedQuery)

  return (
    <Autocomplete
      options={options}
      getOptionLabel={(o) => o.denomination}
      filterOptions={(x) => x}
      loading={isLoading}
      inputValue={inputValue}
      onInputChange={(_e, value) => setInputValue(value)}
      onChange={(_e, value) => {
        if (value) {
          onSelect(value)
          setInputValue('')
        }
      }}
      renderOption={(props, option) => (
        <li {...props} key={option.cisCode}>
          <div>
            <strong>{option.denomination}</strong>
            <br />
            <span style={{ fontSize: '0.85em', color: '#666' }}>
              {option.activeSubstances.join(', ')}
            </span>
          </div>
        </li>
      )}
      renderInput={(params) => (
        <TextField
          {...params}
          label="Rechercher un medicament"
          placeholder="Ex: Warfarine, Fluconazole..."
          slotProps={{
            input: {
              ...params.InputProps,
              endAdornment: (
                <>
                  {isLoading ? <CircularProgress color="inherit" size={20} /> : null}
                  {params.InputProps.endAdornment}
                </>
              ),
            },
          }}
        />
      )}
      noOptionsText={debouncedQuery.length < 2 ? 'Saisissez au moins 2 caracteres' : 'Aucun resultat'}
    />
  )
}
